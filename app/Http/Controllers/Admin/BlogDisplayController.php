<?php

namespace App\Http\Controllers\Admin;

use App\Models\ContentEntry;
use App\Models\SiteSetting;
use App\Support\BlogDisplay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BlogDisplayController
{
    public function edit(): View
    {
        return view('admin.content.display', [
            'fields' => BlogDisplay::FIELDS, 'global' => (BlogDisplay::settings()['global'] ?? []) + BlogDisplay::defaults(),
            'blocks' => ['home' => BlogDisplay::block('home'), 'updates' => BlogDisplay::block('updates')],
            'titles' => ContentEntry::published()->where('type', 'post')->orderBy('title')->pluck('title', 'id'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = ['global' => ['array:'.implode(',', array_keys(BlogDisplay::FIELDS))], 'global.*' => ['boolean']];
        foreach (['home', 'updates'] as $name) {
            foreach ([
                'custom' => ['sometimes', 'boolean'], 'layout' => ['required', Rule::in(BlogDisplay::LAYOUTS)],
                'count' => ['required', 'integer', 'between:1,36'], 'desktop' => ['required', 'integer', 'between:1,5'],
                'tablet' => ['required', 'integer', 'between:1,4'], 'mobile' => ['required', 'integer', 'between:1,2'],
                'category' => ['nullable', 'string', 'max:255'], 'tag' => ['nullable', 'string', 'max:100'],
                'ids' => ['nullable', 'regex:/^\d+(?:\s*,\s*\d+)*$/D', 'max:255'],
                'order' => ['required', 'in:newest,oldest'], 'fit' => ['required', 'in:cover,contain'],
                'ratio' => ['required', 'in:auto,1/1,4/3,3/2,16/9'], 'position' => ['sometimes', 'required', 'in:inherit,center,top,bottom'],
                'gap' => ['required', 'integer', 'between:0,64'], 'radius' => ['required', 'integer', 'between:0,48'],
                'excerpt_length' => ['required', 'integer', 'between:30,800'],
                'more_text' => ['nullable', 'string', 'max:60'], 'pagination' => ['sometimes', 'boolean'],
                'load_more' => ['sometimes', 'boolean'], 'loop' => ['sometimes', 'boolean'],
                'autoplay' => ['required', 'integer', 'between:0,15000'], 'shadow' => ['sometimes', 'boolean'],
                'border' => ['sometimes', 'boolean'], 'reveal' => ['sometimes', 'boolean'],
                'hover' => ['required', 'in:none,lift,zoom'], 'font' => ['required', 'in:inherit,serif,sans-serif'],
                'background' => ['nullable', 'regex:/^#[0-9a-f]{6}$/iD'], 'text' => ['nullable', 'regex:/^#[0-9a-f]{6}$/iD'],
            ] as $field => $validators) {
                $rules["{$name}.{$field}"] = $validators;
            }
            $rules["{$name}.metadata"] = ['array:'.implode(',', array_keys(BlogDisplay::FIELDS))];
            $rules["{$name}.metadata.*"] = ['required', 'in:inherit,show,hide'];
        }
        $data = $request->validate($rules);
        $data['global'] = array_map(fn (string $key): bool => $request->boolean('global.'.$key), array_keys(BlogDisplay::FIELDS));
        $data['global'] = array_combine(array_keys(BlogDisplay::FIELDS), $data['global']);
        foreach (['home', 'updates'] as $name) {
            $block = &$data[$name];
            $block['ids'] = filled($block['ids'] ?? null) ? array_map('intval', explode(',', $block['ids'])) : [];
            foreach (['custom', 'pagination', 'load_more', 'loop', 'shadow', 'border', 'reveal'] as $flag) {
                $block[$flag] = $request->boolean($name.'.'.$flag);
            }
        }

        SiteSetting::updateOrCreate(['key' => 'blog_display'], ['value' => json_encode($data, JSON_THROW_ON_ERROR)]);

        return back()->with('status', 'Blog display settings saved.');
    }
}
