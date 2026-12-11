<?php

namespace App\Http\Controllers;

use App\Models\AgentFeeSetting;
use App\Models\ApplicationWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AgentFeeConfigurationController extends Controller
{
    public function show(Request $request): View
    {
        abort_unless($request->user()->account_type === 'Super Admin', 403);

        return view('crm.configuration.agent-fees', [
            'title' => 'PSC CRM - Agent Fees', 'types' => AgentFeeSetting::TYPES,
            'settings' => AgentFeeSetting::findOrFail(1),
            'workflows' => ApplicationWorkflow::whereIn('category', array_keys(AgentFeeSetting::TYPES))
                ->orderBy('name')->get(['id', 'category', 'name'])->groupBy('category'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->account_type === 'Super Admin', 403);
        $money = ['nullable', 'numeric', 'decimal:0,2', 'between:0,999999999.99'];
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'types' => ['required', 'array:'.implode(',', array_keys(AgentFeeSetting::TYPES))],
            'types.*' => $money,
            'subtypes' => ['sometimes', 'array'],
            'subtypes.*' => ['array:amount,variations'],
            'subtypes.*.amount' => $money,
            'subtypes.*.variations' => ['sometimes', 'array', 'max:20'],
            'subtypes.*.variations.*' => ['array:name,amount'],
            'subtypes.*.variations.*.name' => ['required', 'string', 'max:100'],
            'subtypes.*.variations.*.amount' => $money,
        ], ['subtypes.*.variations.*.name.required' => 'Enter a variation name.']);

        $workflows = ApplicationWorkflow::whereIn('category', array_keys(AgentFeeSetting::TYPES))->pluck('id')->all();
        $subtypes = [];
        foreach ($data['subtypes'] ?? [] as $id => $subtype) {
            if (! in_array((string) $id, array_map('strval', $workflows), true)) {
                throw ValidationException::withMessages(['subtypes' => 'Select a valid application subtype.']);
            }
            $variations = [];
            $names = [];
            foreach ($subtype['variations'] ?? [] as $index => $variation) {
                $name = mb_strtolower($variation['name']);
                if (isset($names[$name])) {
                    throw ValidationException::withMessages(["subtypes.$id.variations.$index.name" => 'Variation names must be different.']);
                }
                $names[$name] = true;
                $variations[] = ['name' => $variation['name'], 'amount' => $this->cents($variation['amount'] ?? null)];
            }
            $subtypes[$id] = [
                'amount' => count($variations) === 1 ? $variations[0]['amount'] : $this->cents($subtype['amount'] ?? null),
                'variations' => count($variations) > 1 ? $variations : [],
            ];
        }

        DB::transaction(function () use ($data, $subtypes): void {
            $settings = AgentFeeSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            if ((int) $data['version'] !== $settings->version) {
                throw ValidationException::withMessages(['version' => 'Agent fees changed. Reload the page and try again.']);
            }
            $settings->update([
                'fees' => ['types' => array_map(fn ($value) => $this->cents($value), $data['types']), 'subtypes' => $subtypes],
                'version' => $settings->version + 1,
            ]);
        });

        return redirect()->route('configuration.agent-fees')->with('success', 'Agent fees saved.');
    }

    private function cents(mixed $value): ?int
    {
        return $value === null ? null : (int) round((float) $value * 100);
    }
}
