<?php

namespace Tests\Feature;

use App\Jobs\SendAccommodationNotice;
use App\Mail\ContactFormMessage;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\AccommodationBooking;
use App\Services\AccommodationPayments;
use App\Services\AccommodationPolicy;
use App\Services\WebsiteAlerts;
use Carbon\CarbonImmutable;
use Database\Seeders\HospitalityShowcaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AccommodationTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_search_and_checkout_use_real_inventory_and_hide_guest_details_behind_a_signature(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        Queue::fake([SendAccommodationNotice::class]);
        $this->settings(['pay_on_arrival' => true]);
        $type = $this->room(2);
        $stay = $this->stay($type);

        $this->get(route('accommodation.rooms', $stay))->assertOk()->assertSee('Available for your dates');
        $this->get(route('accommodation.room', 'garden-stay'))->assertOk()->assertSee('Check availability and book');
        $this->post(route('accommodation.advance'), $stay + ['step' => 1])->assertRedirect();
        $this->post(route('accommodation.advance'), $this->guest() + ['step' => 2])->assertRedirect();
        $this->post(route('accommodation.advance'), ['step' => 3])->assertRedirect(route('accommodation.review'));
        $this->get(route('accommodation.review'))->assertOk()->assertSee('USD 160.00')->assertDontSee('Card number');
        $redirect = $this->post(route('accommodation.reserve'), ['payment' => 'arrival', 'terms' => '1', 'terms_version' => session('accommodation.checkout.terms_version'), 'total_minor' => 1])->assertRedirect();
        $booking = DB::table('accommodation_bookings')->first();
        self::assertSame(16000, (int) $booking->total_minor);
        self::assertNotSame($this->guest()['name'], $booking->guest);
        $guest = AccommodationBooking::guest($booking);
        self::assertSame(AccommodationPolicy::version($guest['terms_snapshot']), $guest['terms_version']);
        self::assertSame(16000, (int) $booking->deposit_minor);
        $this->assertDatabaseCount('accommodation_nights', 4);
        Queue::assertPushed(SendAccommodationNotice::class, fn ($job) => $job->eventKey === $booking->id.':reservation_requested:');

        $this->get($redirect->headers->get('Location'))->assertOk()->assertSee('Your reservation is pending')->assertSee($this->guest()['name']);
        $this->get(route('accommodation.confirmation', ['reference' => $booking->reference]))->assertForbidden();
        $invoice = URL::temporarySignedRoute('accommodation.document', now()->addHour(), ['document' => 'invoice', 'reference' => $booking->reference], absolute: false);
        $this->get($invoice)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF-1.4', false);
        $receipt = URL::temporarySignedRoute('accommodation.document', now()->addHour(), ['document' => 'receipt', 'reference' => $booking->reference], absolute: false);
        $this->get($receipt)->assertNotFound();
        SiteSetting::where('key', 'accommodation')->update(['value' => json_encode(['policy' => 'Future bookings only.'])]);
        $terms = URL::temporarySignedRoute('accommodation.document', now()->addHour(), ['document' => 'terms', 'reference' => $booking->reference], absolute: false);
        $this->get($terms)->assertOk()->assertSee($guest['terms_version'])->assertDontSee('Future bookings only.');
        $this->get(route('accommodation.policy.download'))->assertOk()->assertSee('Future bookings only.');
        $this->post(route('accommodation.reserve'), ['payment' => 'arrival', 'terms' => '1'])->assertRedirect();
        $this->assertDatabaseCount('accommodation_bookings', 1);
        $this->get(route('accommodation.rooms', $stay))->assertOk()->assertSee('No rooms available for these dates');
    }

    public function test_overlapping_holds_are_refused_departure_is_not_occupied_and_expiry_releases_rooms(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        $this->settings(['hold_minutes' => 10]);
        $type = $this->room();
        $service = app(AccommodationBooking::class);
        $stay = $this->stay($type, ['rooms' => 1]);
        $one = $service->reserve($stay, $this->guest(), [], (string) Str::uuid(), []);
        try {
            $service->reserve($stay, $this->guest(), [], (string) Str::uuid(), []);
            self::fail('Overlapping reservation was accepted.');
        } catch (ValidationException $error) {
            self::assertArrayHasKey('check_in', $error->errors());
        }
        $adjacent = $service->reserve(array_replace($stay, ['check_in' => '2026-12-15', 'check_out' => '2026-12-16']), $this->guest(), [], (string) Str::uuid(), []);
        $this->assertDatabaseHas('accommodation_nights', ['booking_id' => $adjacent->id, 'night' => '2026-12-15']);
        $this->travel(11)->minutes();
        $service->reserve($stay, $this->guest(), [], (string) Str::uuid(), []);
        $this->assertDatabaseHas('accommodation_bookings', ['id' => $one->id, 'status' => 'expired']);
        $this->assertDatabaseMissing('accommodation_nights', ['booking_id' => $one->id]);
    }

    public function test_server_verifies_pesapal_amount_and_records_deposit_only_once(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        $this->settings(['online_payments' => true]);
        config(['pesapal.environment' => 'sandbox', 'pesapal.consumer_key' => 'sandbox-key', 'pesapal.consumer_secret' => 'sandbox-secret',
            'pesapal.accommodation_notification_id' => (string) Str::uuid(), 'pesapal.public_url' => 'https://staging.example.org', 'pesapal.currencies' => ['USD']]);
        $booking = app(AccommodationBooking::class)->reserve($this->stay($this->room(), ['rooms' => 1, 'check_in' => '2026-12-15', 'check_out' => '2026-12-17']), $this->guest(), [], (string) Str::uuid(), []);
        $tracking = (string) Str::uuid();
        Http::preventStrayRequests();
        $base = 'https://cybqa.pesapal.com/pesapalv3/api';
        $confirmedAmount = 24.01;
        Http::fake([
            $base.'/Auth/RequestToken' => Http::response(['token' => 'sandbox-token', 'status' => 200]),
            $base.'/Transactions/SubmitOrderRequest' => fn ($request) => Http::response([
                'merchant_reference' => $request['id'], 'order_tracking_id' => $tracking, 'redirect_url' => 'https://cybqa.pesapal.com/checkout/example', 'status' => 200,
            ]),
            $base.'/Transactions/GetTransactionStatus*' => function () use (&$confirmedAmount) {
                $payment = DB::table('accommodation_payments')->first();

                return Http::response(['merchant_reference' => $payment->reference, 'currency' => 'USD', 'amount' => $confirmedAmount, 'status_code' => 1, 'status' => 200]);
            },
        ]);
        $payments = app(AccommodationPayments::class);
        self::assertSame('https://cybqa.pesapal.com/checkout/example', $payments->start($booking, 'deposit'));
        $attempt = DB::table('accommodation_payments')->first();
        self::assertSame(2400, (int) $attempt->amount_minor);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/SubmitOrderRequest')
            && $request['id'] === $attempt->reference && str_ends_with($request['callback_url'], '/accommodation/booking/callback'));
        self::assertNull($payments->verify($attempt->reference, $tracking));
        $this->assertDatabaseHas('accommodation_bookings', ['status' => 'awaiting_payment', 'paid_minor' => 0]);
        $confirmedAmount = 24;
        $query = ['OrderMerchantReference' => $attempt->reference, 'OrderTrackingId' => $tracking];
        $this->getJson(route('accommodation.ipn', $query))->assertOk();
        $this->getJson(route('accommodation.ipn', $query))->assertOk();
        $this->assertDatabaseHas('accommodation_bookings', ['id' => $booking->id, 'paid_minor' => 2400, 'payment_status' => 'partial', 'status' => 'confirmed', 'expires_at' => null]);
        $this->assertDatabaseCount('accommodation_payments', 1);
        $this->assertDatabaseCount('donations', 0);
        $this->get(route('accommodation.callback', $query))->assertRedirect(route('accommodation.manage'));
    }

    public function test_standalone_meals_enforce_capacity_and_transport_staff_cannot_open_guest_or_finance_records(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        $this->settings();
        $meal = $this->item('meal', ['capacity' => 3, 'prices' => ['USD' => 1000]]);
        $service = app(AccommodationBooking::class);
        $data = ['kind' => 'meal', 'currency' => 'USD', 'service_date' => '2026-12-15', 'adults' => 2, 'children' => 0];
        $booking = $service->reserve($data, $this->guest(), ['meal_id' => $meal], (string) Str::uuid(), []);
        try {
            $service->reserve($data, $this->guest(), ['meal_id' => $meal], (string) Str::uuid(), []);
            self::fail('Meal inventory exceeded the configured capacity.');
        } catch (ValidationException $error) {
            self::assertArrayHasKey('meal_id', $error->errors());
        }
        $transport = User::factory()->create();
        DB::table('accommodation_staff')->insert(['user_id' => $transport->id, 'permission' => 'transport']);
        $this->actingAs($transport)->get(route('admin.accommodation.section', 'transfers'))->assertOk();
        $this->get(route('admin.accommodation.section', 'meal-orders'))->assertForbidden();
        $this->get(route('admin.accommodation.section', 'finance'))->assertForbidden();
        $this->get(route('admin.accommodation.booking', $booking->id))->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.accommodation.dashboard'))->assertOk()->assertSee('Room occupancy');
        $this->get(route('admin.accommodation.section', 'meal-orders'))->assertOk()->assertSee('Available meal');
        $this->get(route('admin.accommodation.section', 'settings'))->assertOk();
    }

    public function test_admin_blocks_inventory_and_records_payments_and_refunds_in_accommodation_only(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        $this->settings(['pay_on_arrival' => true]);
        $type = $this->room();
        $room = DB::table('accommodation_rooms')->value('id');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $path = route('admin.accommodation.block', $room);
        $dates = ['start' => '2026-12-13', 'end' => '2026-12-15', 'reason' => 'Maintenance'];
        $stay = $this->stay($type, ['rooms' => 1]);
        $this->post($path, $dates + ['action' => 'block'])->assertSessionHasNoErrors();
        $this->get(route('accommodation.rooms', $stay))->assertOk()->assertSee('No rooms available for these dates');
        $this->post($path, $dates + ['action' => 'release'])->assertSessionHasNoErrors();
        $booking = app(AccommodationBooking::class)->reserve($stay, $this->guest(), [], (string) Str::uuid(), []);
        $this->get(route('admin.accommodation.booking', $booking->id))->assertOk();
        $payment = route('admin.accommodation.payment', $booking->id);
        $this->post($payment, ['reference' => 'CASH-101', 'amount' => '80', 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->post($payment, ['reference' => 'RETURN-101', 'amount' => '10.25', 'method' => 'refund'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('accommodation_bookings', ['id' => $booking->id, 'paid_minor' => 6975, 'status' => 'confirmed', 'payment_status' => 'partial']);
        $this->assertDatabaseCount('donations', 0);
        $this->get(route('admin.accommodation.export'))->assertOk()->assertDownload('nasenyi-accommodation-transactions.csv');
    }

    public function test_guest_adds_meals_after_confirming_a_signed_quote(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        $this->settings();
        $service = app(AccommodationBooking::class);
        $booking = $service->reserve($this->stay($this->room(), ['rooms' => 1]), $this->guest(), [], (string) Str::uuid(), []);
        DB::table('accommodation_bookings')->where('id', $booking->id)->update(['status' => 'confirmed', 'expires_at' => null]);
        $meal = $this->item('meal', ['capacity' => 7, 'prices' => ['USD' => 1200]]);
        $selection = ['item_id' => $meal, 'service_date' => '2026-12-14'];
        $this->post(route('accommodation.addon.quote', ['reference' => $booking->reference]), $selection)->assertForbidden();
        $this->post(AccommodationBooking::link($booking, 'accommodation.addon.quote'), $selection)->assertOk()->assertSee('USD 24.00');
        $key = session('accommodation.additional.key');
        $this->post(AccommodationBooking::link($booking, 'accommodation.addon'), ['key' => $key, 'total' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('accommodation_bookings', ['id' => $booking->id, 'total_minor' => 10400]);
        $this->assertDatabaseHas('accommodation_orders', ['booking_id' => $booking->id, 'item_id' => $meal, 'quantity' => 2]);
        $this->post(AccommodationBooking::link($booking, 'accommodation.addon'), ['key' => $key])->assertSessionHasErrors('service');
        $this->assertDatabaseCount('accommodation_orders', 1);
    }

    public function test_vehicle_and_driver_cannot_be_allocated_to_overlapping_transfers(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        $this->settings();
        $service = app(AccommodationBooking::class);
        $data = ['kind' => 'transfer', 'currency' => 'USD', 'service_date' => '2026-12-15', 'service_time' => '12:00', 'adults' => 2];
        $route = $this->item('transfer', ['prices' => ['USD' => 5000], 'capacity' => 4, 'luggage' => 4, 'concurrent' => 2, 'slot_minutes' => 90]);
        $vehicle = $this->item('vehicle', ['capacity' => 4, 'luggage' => 4]);
        $driver = $this->item('driver', []);
        foreach (['first@example.test', 'second@example.test'] as $email) {
            $service->reserve($data, ['email' => $email] + $this->guest(), ['transfer_id' => $route], (string) Str::uuid(), []);
        }
        $orders = DB::table('accommodation_orders')->orderBy('id')->pluck('id');
        $staff = User::factory()->create();
        DB::table('accommodation_staff')->insert(['user_id' => $staff->id, 'permission' => 'transport']);
        $assignment = ['status' => 'driver_assigned', 'driver_id' => $driver, 'vehicle_id' => $vehicle];
        $this->actingAs($staff)->patch(route('admin.accommodation.order', $orders[0]), $assignment)->assertSessionHasNoErrors();
        $this->patch(route('admin.accommodation.order', $orders[1]), $assignment)->assertSessionHasErrors('vehicle_id');
        $this->assertDatabaseHas('accommodation_orders', ['id' => $orders[0], 'driver_id' => $driver, 'vehicle_id' => $vehicle]);
        $this->assertDatabaseHas('accommodation_orders', ['id' => $orders[1], 'driver_id' => null, 'vehicle_id' => null]);
    }

    public function test_retention_removes_guest_data_only_from_old_unpaid_reservations_without_transactions(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        $this->settings(['unpaid_guest_retention_days' => 30]);
        $service = app(AccommodationBooking::class);
        $stay = $this->stay($this->room(2), ['rooms' => 1]);
        $abandoned = $service->reserve($stay, $this->guest(), [], (string) Str::uuid(), []);
        $hasPaymentRecord = $service->reserve($stay, $this->guest(), [], (string) Str::uuid(), []);
        DB::table('accommodation_bookings')->whereIn('id', [$abandoned->id, $hasPaymentRecord->id])
            ->update(['status' => 'cancelled', 'updated_at' => now()->subDays(31)]);
        DB::table('accommodation_payments')->insert(['booking_id' => $hasPaymentRecord->id, 'reference' => 'retain-failed',
            'method' => 'pesapal', 'status' => 'failed', 'currency' => 'USD', 'amount_minor' => 8000]);

        $service->anonymizeUnpaidGuests();
        $redacted = DB::table('accommodation_bookings')->find($abandoned->id);
        $retained = DB::table('accommodation_bookings')->find($hasPaymentRecord->id);
        self::assertSame('', AccommodationBooking::guest($redacted)['email']);
        self::assertSame($this->guest()['email'], AccommodationBooking::guest($retained)['email']);
        self::assertSame($redacted->reference, $abandoned->reference);
    }

    public function test_supplied_hospitality_content_and_quotation_flow_are_public(): void
    {
        Mail::fake();
        $this->get(route('accommodation.page', 'policies'))->assertOk()
            ->assertSee('21. Acceptance of Terms')->assertSee('50%')->assertSee('Download Booking Policy');
        $this->get(route('accommodation.privacy'))->assertOk()->assertSee('Information we collect');
        $this->get(route('accommodation.page', 'airport-transfers'))->assertOk()->assertSee('Book Round-Trip Transfer');
        $this->get(route('accommodation.page', 'kosher-meals'))->assertOk()->assertSee('nasenyi-dining-menu.pdf');
        $this->get(route('accommodation.page', 'packages'))->assertOk()->assertSee('Compare packages')->assertSee('USD 88');
        $this->get(route('accommodation.journey', 'jewish-festivals'))->assertOk()->assertSee('Sukkot');
        $this->get(route('accommodation.enquiry.show', ['kind' => 'package', 'selection' => 'custom-journey']))->assertOk()->assertSee('Select your preferred services');
        $this->get(route('accommodation.page', 'gallery'))->assertOk()->assertSee('People &amp; Culture', false);

        $data = ['name' => 'Journey Guest', 'email' => 'journey@example.test', 'arrival' => now('Africa/Kampala')->addWeek()->toDateString(), 'guests' => 2, 'duration' => 7];
        $route = route('accommodation.enquiry.store', ['kind' => 'package', 'selection' => 'custom-journey']);
        $this->post($route, $data + ['services' => ['Unknown option']])->assertSessionHasErrors('services.0');
        $this->post($route, $data + ['services' => ['Accommodation', 'Breakfast']])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertDatabaseHas('contact_messages', ['email' => 'journey@example.test']);
        self::assertStringContainsString('Accommodation, Breakfast', DB::table('contact_messages')->value('message'));
        Mail::assertSent(ContactFormMessage::class,
            fn ($mail) => $mail->hasTo('info@nasenyijewishcommunity.or.ug'));
    }

    public function test_staff_need_the_deposit_to_confirm_and_payment_or_an_agreement_to_check_in(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 12:00', AccommodationBooking::ZONE));
        $this->settings(['pay_on_arrival' => true]);
        $staff = User::factory()->create();
        DB::table('accommodation_staff')->insert(['user_id' => $staff->id, 'permission' => 'reception']);
        $stay = $this->stay($this->room(), ['rooms' => 1, 'check_in' => '2026-12-15', 'check_out' => '2026-12-16']);
        $booking = app(AccommodationBooking::class)->reserve($stay, $this->guest(), [], (string) Str::uuid(), [], offline: true);
        $statusRoute = route('admin.accommodation.booking.status', $booking->id);

        $this->actingAs($staff)->patch($statusRoute, ['status' => 'confirmed'])->assertSessionHasErrors('status');
        app(AccommodationPayments::class)->record($booking->id, ['amount' => '12.00', 'method' => 'cash', 'reference' => 'test-deposit']);
        $this->assertDatabaseHas('accommodation_bookings', ['id' => $booking->id, 'status' => 'confirmed', 'paid_minor' => 1200]);

        $this->travelTo(AccommodationPolicy::arrival($stay['check_in']));
        $this->patch($statusRoute, ['status' => 'checked_in'])->assertSessionHasErrors('status');
        $this->patch($statusRoute, ['status' => 'checked_in', 'written_balance_agreement' => '1'])->assertSessionHasNoErrors();
        $saved = DB::table('accommodation_bookings')->find($booking->id);
        self::assertSame('checked_in', $saved->status);
        self::assertSame($staff->id, AccommodationBooking::decode($saved->quote)['written_balance_agreement']['verified_by']);
    }

    public function test_staff_can_edit_programmes_menu_and_photos_and_see_enquiries_in_notifications(): void
    {
        Mail::fake();
        $this->seed(HospitalityShowcaseSeeder::class);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $existing = DB::table('accommodation_catalog')->where('slug', 'shabbat-weekend')->where('kind', 'journey')->first();

        $this->post(route('admin.accommodation.save', 'journey'), [
            'id' => $existing->id, 'name' => 'Shabbat and community weekend', 'slug' => 'shabbat-weekend', 'description' => 'A weekend with the community.',
            'duration' => '3 days / 2 nights', 'display_rate' => 'USD 44', 'programme_text' => 'Friday | Guest welcome',
            'image' => '/media/headers/community.webp', 'published' => '1',
        ])->assertSessionHasNoErrors();
        $this->get(route('accommodation.journey', 'shabbat-weekend'))->assertOk()
            ->assertSee('Shabbat and community weekend')->assertSee('Guest welcome')->assertSee('/media/headers/community.webp');

        $this->post(route('admin.accommodation.save', 'menu'), [
            'name' => 'Garden plate', 'slug' => 'garden-plate', 'description' => 'Seasonal vegetables.',
            'category' => 'Ugandan kitchen', 'menu_item' => '1', 'price_ugx' => '12000', 'published' => '1',
            'image' => '/media/hospitality/salad.webp',
        ])->assertSessionHasNoErrors();
        $this->get(route('accommodation.page', 'kosher-meals'))->assertOk()->assertSee('Garden plate')->assertSee('12,000')->assertSee('salad.webp');

        $parameters = ['kind' => 'transfer', 'selection' => 'round-trip'];
        $input = ['name' => 'Test Guest', 'email' => 'visitor@example.test', 'guests' => 2, 'origin' => 'Entebbe', 'destination' => 'Nasenyi',
            'arrival' => now(AccommodationBooking::ZONE)->addWeek()->toDateString()];
        $this->post(route('accommodation.enquiry.store', $parameters), $input)->assertSessionHasErrors('return_date');
        $this->post(route('accommodation.enquiry.store', $parameters), $input + [
            'return_date' => now(AccommodationBooking::ZONE)->addDays(9)->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->get(route('admin.notifications'))->assertOk()->assertSee('New quotation')->assertSee('Round-Trip Transfers');
        $this->getJson(route('admin.notifications.pulse'))->assertJsonPath('unread', 1)
            ->assertJsonPath('website.0.label', 'New quotation · Round-Trip Transfers');
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('New quotation');
        $message = DB::table('contact_messages')->where('email', 'visitor@example.test')->value('id');
        $this->patch(route('admin.inbox.update', $message))->assertRedirect();
        $this->getJson(route('admin.notifications.pulse'))->assertJsonPath('unread', 0);
        Mail::assertSent(ContactFormMessage::class, fn ($mail) => $mail->hasTo(WebsiteAlerts::INBOX));
    }

    public function test_refund_entitlement_uses_east_africa_check_in_and_inclusive_deadlines(): void
    {
        $booking = (object) ['status' => 'confirmed', 'check_in' => '2026-12-20',
            'quote' => json_encode(['balance_due_at' => '2026-12-17T14:00:00+03:00', 'check_in_time' => '14:00'])];
        $checkIn = AccommodationPolicy::arrival($booking->check_in);
        self::assertSame(100, AccommodationPolicy::refundPercent($booking, $checkIn->subDays(7)));
        self::assertSame(50, AccommodationPolicy::refundPercent($booking, $checkIn->subDays(7)->addSecond()));
        self::assertSame(50, AccommodationPolicy::refundPercent($booking, $checkIn->subHours(72)));
        self::assertSame(0, AccommodationPolicy::refundPercent($booking, $checkIn->subHours(72)->addSecond()));
    }

    private function settings(array $values = []): void
    {
        SiteSetting::factory()->create(['key' => 'accommodation', 'value' => json_encode($values + ['notice_email' => false])]);
    }

    private function room(int $units = 1): int
    {
        $id = DB::table('accommodation_room_types')->insertGetId([
            'slug' => 'garden-stay', 'name' => 'Garden stay', 'description' => 'A published test room.', 'capacity' => 2,
            'prices' => json_encode(['USD' => 4000, 'UGX' => 150000]), 'published' => true, 'featured' => true,
        ]);
        foreach (range(1, $units) as $unit) {
            DB::table('accommodation_rooms')->insert(['room_type_id' => $id, 'label' => 'G-'.$unit, 'status' => 'ready']);
        }

        return $id;
    }

    private function item(string $kind, array $options): int
    {
        return DB::table('accommodation_catalog')->insertGetId([
            'kind' => $kind, 'slug' => 'available-'.$kind, 'name' => 'Available '.$kind, 'description' => 'A published test service.',
            'data' => json_encode($options), 'published' => true,
        ]);
    }

    private function stay(int $room, array $overrides = []): array
    {
        return $overrides + ['kind' => 'room', 'room_type_id' => $room, 'currency' => 'USD', 'rooms' => 2, 'adults' => 2, 'children' => 0,
            'check_in' => '2026-12-13', 'check_out' => '2026-12-15'];
    }

    private function guest(): array
    {
        return ['name' => 'Test Guest', 'email' => 'test-guest@example.test', 'phone' => '+256700000001'];
    }
}
