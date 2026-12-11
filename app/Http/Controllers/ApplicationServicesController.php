<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\AgentFeeSetting;
use App\Models\ApplicationService;
use App\Models\ServiceCost;
use App\Models\ServiceAgreementTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ApplicationServicesController extends Controller
{
    public function save(Request $request, int $application, ?int $service = null): JsonResponse
    {
        $disk = Storage::disk('local');
        $newPath = null;
        $oldPath = null;

        try {
            DB::transaction(function () use ($request, $application, $service, &$newPath, &$oldPath): void {
                $record = $this->studyApplication($request, $application, lock: true);
                $row = $service ? $record->services()->findOrFail($service) : $record->services()->make();
                $selection = $request->validate(['type' => ['required', 'string', 'max:25']])['type'];
                $sameService = $row->exists && $row->selection() === $selection;
                $type = preg_match('/^cost-([1-9][0-9]{0,19})$/D', $selection, $matches) ? 'cost' : $selection;
                abort_if($record->category !== 'Study' && in_array($type, ['visa', 'oshc', 'gsr'], true) && ! $sameService, 404);
                if ((! isset(ApplicationService::TYPES[$type]) && $type !== 'cost')
                    || (in_array($type, ['afp', 'other'], true) && ! $sameService)
                    || ($type === 'cost' && ! isset($matches[1]))) {
                    throw ValidationException::withMessages(['type' => 'Select an available service.']);
                }
                $gst = $request->validate(['apply_gst' => ['sometimes', 'boolean']]);
                $cost = null;
                $money = ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999.99'];
                $details = $request->validate(match ($type) {
                    'oshc' => [
                        'provider' => ['required', Rule::in(ApplicationService::PROVIDERS)],
                        'cover' => ['required', Rule::in(ApplicationService::COVERS)],
                        'starts' => ['required', 'date_format:Y-m-d'],
                        'ends' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts'],
                        'amount' => $money,
                    ],
                    'agent' => ['amount' => $money, 'agent_fee_variation' => ['nullable', 'string', 'max:100']],
                    'government' => ['amount' => $money, 'name' => ['required', 'string', 'max:150']],
                    'other' => ['amount' => $money, 'description' => ['required', 'string', 'max:2000']],
                    'translation', 'afp' => ['quantity' => ['required', 'integer', 'min:1', 'max:999']],
                    'consultation' => [
                        'duration' => ['required', 'integer', 'min:15', 'max:9990', 'multiple_of:15'],
                        'discount' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
                    ],
                    'gsr' => [],
                    'cost' => [],
                    'visa' => [
                        'option' => ['required', 'string', 'size:64'],
                        'quantities' => ['nullable', 'array:adult,child,stac,instalment'],
                        'quantities.*' => ['required', 'integer', 'min:0', 'max:999'],
                    ],
                });
                $request->validate(['screenshot' => $type === 'oshc'
                    ? ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120'] : ['prohibited']]);

                if ($type === 'gsr' && $record->services()->where('type', 'gsr')->where('id', '!=', $row->id ?? 0)->exists()) {
                    throw ValidationException::withMessages(['type' => 'Only one GSR service can be added per application.']);
                }

                if (in_array($type, ApplicationService::CONFIGURED_TYPES, true)) {
                    $cost = ServiceCost::query()->where('key', $type)->firstOrFail();
                    $details['name'] = $sameService ? $row->serviceName() : $cost->name;
                    $details['rate'] = $sameService ? $row->details['rate'] : $cost->amount_cents;
                    $total = $details['rate'] * (int) ($details['quantity'] ?? 1);
                    if ($type === 'consultation') {
                        $subtotal = (int) round($details['rate'] * (int) $details['duration'] / 60);
                        $total = $subtotal - (int) round($subtotal * (float) ($details['discount'] ?? 0) / 100);
                    }
                } elseif ($type === 'afp') {
                    $details['rate'] = $row->details['rate'];
                    $total = $details['rate'] * (int) $details['quantity'];
                } elseif ($type === 'cost') {
                    $cost = $sameService ? null : ServiceCost::query()->whereNull('key')->find($matches[1]);
                    if (! $sameService && ! $cost) {
                        throw ValidationException::withMessages(['type' => 'Select an available service cost.']);
                    }
                    $requiresDescription = $cost?->description_required ?? $row->details['description_required'];
                    $details = $request->validate([
                        'amount' => $money,
                        'description' => [$requiresDescription ? 'required' : 'nullable', 'string', 'max:2000'],
                    ]);
                    $details['name'] = $cost?->name ?? $row->serviceName();
                    $details['description_required'] = $requiresDescription;
                    $details['cost_id'] = $matches[1];
                    $total = (int) round((float) $details['amount'] * 100);
                } elseif ($type === 'agent') {
                    $variation = $details['agent_fee_variation'] ?? null;
                    $savedVariation = $sameService ? ($row->details['agent_fee_variation'] ?? null) : null;
                    if ($variation !== null && $variation !== $savedVariation
                        && ! in_array($variation, array_column(AgentFeeSetting::forApplication($record)['variations'], 'name'), true)) {
                        throw ValidationException::withMessages(['agent_fee_variation' => 'Select an available agent fee variation.']);
                    }
                    $details['name'] = ApplicationService::TYPES['agent'].($variation === null ? '' : ' · '.$variation);
                    $total = (int) round((float) $details['amount'] * 100);
                } elseif ($type === 'visa') {
                    [$details, $total] = $this->visaDetails($details, $row);
                } else {
                    $total = (int) round((float) $details['amount'] * 100);
                }

                $savedGst = $sameService ? ($row->details['gst_enabled'] ?? null) : null;
                if ($savedGst === null && $sameService && $type === 'cost') {
                    $cost = ServiceCost::query()->find($details['cost_id']);
                }
                $gstEnabled = $savedGst ?? $cost?->gst_enabled ?? false;
                $previousGst = $sameService ? ($row->details['gst_applies'] ?? $gstEnabled) : $gstEnabled;
                $details['gst_enabled'] = $gstEnabled;
                $details['gst_applies'] = $gstEnabled && ($request->user()->canOverrideServiceGst()
                    ? (bool) ($gst['apply_gst'] ?? $previousGst)
                    : $previousGst);

                $group = $sameService ? ($row->details['cost_group'] ?? null) : null;
                $group ??= $cost?->group;
                if ($group === null && $type === 'cost' && $sameService) {
                    $group = ServiceCost::query()->find($details['cost_id'])?->group;
                }
                if ($group !== null) {
                    $details['cost_group'] = $group;
                }

                $screenshot = $type === 'oshc' ? $row->screenshot : null;
                if ($request->hasFile('screenshot')) {
                    $newPath = $request->file('screenshot')->store('application-services', 'local');
                    abort_unless($newPath, 503, 'The screenshot could not be saved.');
                    $screenshot = $newPath;
                }
                $oldPath = $screenshot !== $row->screenshot ? $row->screenshot : null;
                $row->fill(['type' => $type, 'details' => $details, 'total_cents' => $total, 'screenshot' => $screenshot])->save();
            });
        } catch (Throwable $exception) {
            if ($newPath) {
                $disk->delete($newPath);
            }
            throw $exception;
        }

        if ($oldPath) {
            $disk->delete($oldPath);
        }

        return response()->json(['message' => 'Service saved.']);
    }

    public function destroy(Request $request, int $application, int $service): JsonResponse
    {
        $path = DB::transaction(function () use ($request, $application, $service): ?string {
            $record = $this->studyApplication($request, $application, lock: true);
            $row = $record->services()->findOrFail($service);
            $row->delete();

            return $row->screenshot;
        });
        if ($path) {
            Storage::disk('local')->delete($path);
        }

        return response()->json(['message' => 'Service removed.']);
    }

    public function screenshot(Request $request, int $application, int $service): StreamedResponse
    {
        $row = $this->studyApplication($request, $application)->services()->findOrFail($service);
        $disk = Storage::disk('local');
        abort_unless($row->screenshot && $disk->exists($row->screenshot), 404);

        return $disk->download($row->screenshot, null, ['Cache-Control' => 'private, no-store']);
    }

    private function studyApplication(Request $request, int $application, bool $lock = false): Application
    {
        return Application::query()->assignedTo($request->user())
            ->whereIn('category', ['Study', ...array_keys(ServiceAgreementTemplate::TYPES)])
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($application);
    }

    private function visaDetails(array $details, ApplicationService $row): array
    {
        $option = $row->type === 'visa' && $row->details['option'] === $details['option']
            ? $row->details : (ApplicationService::visaOptions()[$details['option']] ?? null);
        if (! $option) {
            throw ValidationException::withMessages(['option' => 'Select a configured visa fee.']);
        }

        $total = 0;
        $quantities = [];
        foreach ($option['rates'] as $key => $rate) {
            $quantities[$key] = $key === 'primary' ? 1 : (int) ($details['quantities'][$key] ?? 0);
            $total += $rate * $quantities[$key];
        }

        return [[
            'option' => $details['option'], 'name' => $option['name'],
            'rates' => $option['rates'], 'quantities' => $quantities,
        ], $total];
    }
}
