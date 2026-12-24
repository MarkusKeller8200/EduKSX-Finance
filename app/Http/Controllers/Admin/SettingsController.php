<?php

namespace App\Http\Controllers\Admin;

use App\Finance\Hrm2;
use App\Http\Controllers\Controller;
use App\Models\CostCenter;
use EduKSX\Core\Settings\SettingDefinition;
use EduKSX\Core\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Einstellungen des Moduls und Kostenstellen (Funktion nach HRM2) */
final class SettingsController extends Controller
{
    private const GROUPS = ['finance' => 'Kostenkontrolle', 'imprint' => 'Impressum', 'links' => 'Links', 'auth' => 'Anmeldung'];

    public function edit(Settings $settings): Response
    {
        $groups = [];
        foreach (self::GROUPS as $key => $label) {
            $items = array_filter($settings->definitions(), fn (SettingDefinition $d) => $d->group === $key);
            $groups[] = ['key' => $key, 'label' => $label, 'items' => array_values(array_map(fn (SettingDefinition $d) => [
                'key' => $d->key, 'type' => $d->type, 'label' => $d->label, 'hint' => $d->hint, 'unit' => $d->unit, 'min' => $d->min, 'max' => $d->max,
                'value' => $settings->get($d->key), 'locked' => $settings->locked($d->key) !== null,
            ], $items))];
        }

        return Inertia::render('admin/settings', ['groups' => $groups]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $known = array_keys(array_filter($settings->definitions(), fn (SettingDefinition $d) => isset(self::GROUPS[$d->group])));
        $data = $request->validate(['values' => ['required', 'array']]);
        $values = array_intersect_key($data['values'], array_flip($known));
        $actor = auth()->id();

        return $this->attempt(fn () => $settings->set($values, is_string($actor) ? $actor : null), 'Einstellungen gespeichert.');
    }

    public function costCenters(): Response
    {
        return Inertia::render('admin/cost-centers', [
            'cost_centers' => CostCenter::query()->orderBy('sort_order')->get(['id', 'code', 'name', 'short_name', 'location', 'function_code', 'lock_version']),
            'functions' => Hrm2::FUNCTIONS,
        ]);
    }

    public function updateCostCenter(Request $request, CostCenter $costCenter): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'short_name' => ['required', 'string', 'max:40'],
            'function_code' => ['nullable', 'string', Rule::in(array_map(strval(...), array_keys(Hrm2::FUNCTIONS)))],
            'lock_version' => ['nullable', 'integer'],
        ]);

        return $this->attempt(fn () => DB::transaction(function () use ($costCenter, $data) {
            $costCenter->assertLockVersion($data['lock_version'] ?? null);
            unset($data['lock_version']);
            $costCenter->update($data);
        }), 'Kostenstelle gespeichert.');
    }
}
