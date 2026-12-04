<?php

namespace App\Http\Controllers;

use App\Models\ServiceCost;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ServiceCostConfigurationController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new ServiceCost);
    }

    public function update(Request $request, ServiceCost $serviceCost): RedirectResponse
    {
        return $this->save($request, $serviceCost);
    }

    public function destroy(Request $request, ServiceCost $serviceCost): RedirectResponse
    {
        $this->authorizeConfiguration($request);
        abort_if($serviceCost->key !== null, 403);
        $serviceCost->delete();

        return redirect()->route('configuration', ['tab' => 'service-costs'])
            ->with('success', 'Service cost removed.');
    }

    private function save(Request $request, ServiceCost $cost): RedirectResponse
    {
        $this->authorizeConfiguration($request);
        $group = $cost->group ?? $request->input('group');
        $builtIn = $cost->key !== null;
        $data = $request->validateWithBag($cost->exists ? "cost-{$cost->id}" : "new-".(is_string($group) ? $group : ''), [
            'group' => $cost->exists ? ['prohibited'] : ['required', Rule::in(array_keys(ServiceCost::GROUPS))],
            'name' => ['required', 'string', 'max:150'],
            'amount' => ($group === 'psc' || $cost->key === 'translation')
                ? [$builtIn ? 'required' : 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999.99']
                : ['prohibited'],
            'gst_enabled' => ['sometimes', 'boolean'],
            'description_required' => $builtIn ? ['prohibited'] : ['sometimes', 'boolean'],
        ]);
        $amount = $data['amount'] ?? null;
        $cost->fill([
            'group' => $group,
            'name' => $data['name'],
            'amount_cents' => $amount === null ? null : (int) round((float) $amount * 100),
            'gst_enabled' => (bool) ($data['gst_enabled'] ?? false),
            'description_required' => (bool) ($data['description_required'] ?? false),
        ])->save();

        return redirect()->route('configuration', ['tab' => 'service-costs'])
            ->with('success', 'Service cost saved.');
    }

    private function authorizeConfiguration(Request $request): void
    {
        abort_unless(in_array($request->user()?->account_type, [User::ACCOUNT_TYPE_ADMIN, 'Super Admin'], true), 403);
    }
}
