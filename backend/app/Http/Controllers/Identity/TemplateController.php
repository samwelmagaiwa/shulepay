<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\Identity;
use App\Models\IdentityTemplate;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TemplateController extends Controller
{
    private const MAX_TEMPLATES = 20;

    public function index(): JsonResponse
    {
        IdentityTemplate::ensureDefaults();

        return response()->json(['data' => IdentityTemplate::orderByDesc('is_default')->orderBy('id')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_if(IdentityTemplate::count() >= self::MAX_TEMPLATES, 422, __('messages.identity_action_not_allowed'));

        return response()->json($this->save(new IdentityTemplate, $request), 201);
    }

    public function update(Request $request, IdentityTemplate $template): JsonResponse
    {
        return response()->json($this->save($template, $request));
    }

    public function destroy(IdentityTemplate $template): JsonResponse
    {
        abort_if($template->is_default, 422, __('messages.identity_default_template'));
        $template->delete();
        AuditLogger::log('identity.template_deleted', $template);

        return response()->json(null, 204);
    }

    private function save(IdentityTemplate $template, Request $request): IdentityTemplate
    {
        // Colours are written into style attributes, so only plain hex values are accepted.
        $colors = [];
        foreach (Identity::CATEGORIES as $category) {
            $colors["options.colors.{$category}"] = ['required', 'regex:/^#[0-9a-fA-F]{6}$/'];
        }
        $data = $request->validate($colors + [
            'name' => 'required|string|max:60',
            'orientation' => ['required', Rule::in(IdentityTemplate::ORIENTATIONS)],
            'design' => ['required', Rule::in(IdentityTemplate::DESIGNS)],
            'is_default' => 'boolean',
            'options' => 'required|array',
            'options.signatory_name' => 'nullable|string|max:80',
            'options.header_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'options.back_text' => 'nullable|string|max:400',
            'options.signatory_title' => 'nullable|string|max:60',
            'options.show_dob' => 'boolean',
            'options.show_blood_group' => 'boolean',
            'options.show_emergency' => 'boolean',
        ]);
        $data['is_default'] = (bool) ($data['is_default'] ?? false) || $template->is_default;

        $template->getConnection()->transaction(function () use ($template, $data) {
            if ($data['is_default']) {
                IdentityTemplate::query()
                    ->when($template->exists, fn ($q) => $q->whereKeyNot($template->id))
                    ->update(['is_default' => false]);
            }
            $template->fill($data)->save();
        });
        AuditLogger::log('identity.template_saved', $template);

        return $template;
    }
}
