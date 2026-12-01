<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Support\PSC\RecordNotes;
use App\Support\PSC\CrmAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RecordNotesController extends Controller
{
    public function save(Request $request, string $module, string $recordId, RecordNotes $notes, ?string $noteId = null): JsonResponse
    {
        $record = match ($module) {
            'clients' => app(ClientsController::class)->noteRecord($recordId, $request->user()),
            'leads' => app(LeadsController::class)->noteRecord($recordId, $request->user()),
            'applications' => Application::query()->assignedTo($request->user())->findOrFail($recordId),
            default => abort(404),
        };
        $access = app(CrmAccess::class);
        abort_unless($access->notes($request->user(), $module, write: true), 403);

        $action = match ($request->method()) {
            'POST' => 'store', 'PATCH' => $request->has('pinned') ? 'pin' : 'update', 'DELETE' => 'destroy',
        };
        $data = $request->validate([
            'version' => ['required', 'string', 'size:64'],
            'body' => [in_array($action, ['store', 'update'], true) ? 'required' : 'nullable', 'string', 'max:10000'],
            'source' => ['sometimes', 'string', 'max:50'],
            'pinned' => [$action === 'pin' ? 'required' : 'sometimes', 'boolean'],
        ]);
        $source = $data['source'] ?? 'record';
        $scopedPanel = $module !== 'leads';
        $owner = $notes->owner($record);
        if ($source !== 'record') {
            abort_unless($scopedPanel && $action === 'update', 404);
            $owner = $notes->sources($record, $request->user())[$source] ?? abort(404);
        }
        if ($action === 'pin') {
            abort_unless($module === 'clients' && $source === 'record', 403);
        }
        abort_unless($notes->canEdit($owner, $request->user()), 403);
        $saved = $notes->mutate($owner, $request->user(), $data['version'], $action, $noteId,
            $data['body'] ?? null, $request->boolean('pinned'), $source === 'client');
        $panel = $scopedPanel ? $record->refresh() : $saved;

        return response()->json(['html' => view('components.record-notes', [
            'stored' => $panel->notes, 'module' => $module, 'recordId' => $recordId, 'editable' => true,
            'panelRecord' => $scopedPanel ? $panel : null, 'sharedClient' => ! $scopedPanel && ! $saved->is($record),
            'notice' => $action === 'destroy' ? 'Note removed.' : 'Note saved.',
        ])->render()]);
    }
}
