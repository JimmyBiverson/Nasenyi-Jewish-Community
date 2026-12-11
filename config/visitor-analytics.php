<?php

return [
    'country_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('ANALYTICS_COUNTRY_PROXY_IPS', ''))))),
];
