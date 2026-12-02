<?php

namespace App\Support\PSC;

use App\Models\Application;
use App\Models\Client;
use App\Models\Lead;
use App\Http\Controllers\ClientsController;
use App\Http\Controllers\LeadsController;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecordNotes
{
    public function canEdit(Model $record, User $user): bool
    {
        $module = $record->getTable();

        return app(CrmAccess::class)->notes($user, $module, write: true)
            && (! $record instanceof Client || app(ClientsController::class)->canManageNotes($record, $user));
    }

    public function sources(Model $record, User $user): array
    {
        $access = app(CrmAccess::class);
        if ($record instanceof Client) {
            $sources = [];
            if ($access->notes($user, 'applications')) {
                $sources = Application::query()->assignedTo($user)->with('workflow')
                    ->whereNotNull('notes')->where(fn ($query) => $query
                        ->where('client_id', $record->id)
                        ->orWhere(fn ($query) => $query->where('category', 'Nomination')
                            ->whereNull('client_id')->where('nominee_client_id', $record->id)))
                    ->get()->keyBy(fn (Application $application) => 'application:'.$application->id)->all();
            }

            if ($access->notes($user, 'leads')) {
                $sources += app(LeadsController::class)->visibleLeadQuery($user)
                    ->where('client_id', $record->id)->whereNotNull('notes')
                    ->get()->keyBy(fn (Lead $lead) => 'lead:'.$lead->id)->all();
            }

            return $sources;
        }

        if (($record instanceof Application || $record instanceof Lead) && $access->notes($user, 'clients')) {
            $client = $record->client ?? ($record instanceof Application && $record->category === 'Nomination'
                ? $record->nomineeClient : null);
            if ($client && Client::query()->visibleTo($user)->whereKey($client->id)->exists()) {
                return ['client' => $client];
            }
        }

        return [];
    }

    public function forDisplay(Model $record, User $user): array
    {
        $notes = [];
        foreach (['record' => $record] + $this->sources($record, $user) as $key => $source) {
            $editable = $this->canEdit($source, $user);
            foreach ($this->all($source->notes) as $note) {
                if ($key === 'client' && empty($note['pinned'])) {
                    continue;
                }
                $notes[] = array_merge($note, [
                    'source' => $key, 'sourceRecord' => $source, 'editable' => $editable,
                    'version' => $this->version($source->notes),
                ]);
            }
        }
        usort($notes, fn ($a, $b) => $this->timestamp($b['datetime']) <=> $this->timestamp($a['datetime']));

        return $notes;
    }

    public function version(?string $stored): string
    {
        return hash('sha256', (string) $stored);
    }

    public function all(?string $stored): array
    {
        if (trim((string) $stored) === '') {
            return [];
        }

        $decoded = json_decode($stored, true);
        // Keep a legacy free-text note intact, including paragraph breaks.
        $rows = is_array($decoded) && array_is_list($decoded) ? $decoded : [['body' => $stored]];
        $notes = [];
        foreach ($rows as $index => $row) {
            $row = is_array($row) ? $row : ['body' => (string) $row];
            if (trim((string) ($row['body'] ?? '')) === '') {
                continue;
            }
            $row['id'] ??= hash('sha256', $index.json_encode($row));
            $row['author'] = trim((string) ($row['author'] ?? '')) ?: 'Author not recorded';
            $row['datetime'] = $row['datetime'] ?? null;
            $notes[] = $row;
        }

        // PHP's stable sort preserves the stored order when timestamps tie.
        usort($notes, fn ($a, $b) => $this->timestamp($b['datetime']) <=> $this->timestamp($a['datetime']));

        return $notes;
    }

    private function timestamp(?string $value): int
    {
        try {
            return $value ? Carbon::parse($value)->getTimestamp() : 0;
        } catch (\Throwable) {
            return 0;
        }
    }

    public function displayDate(?string $value): string
    {
        return $this->timestamp($value) ? Carbon::parse($value)->format('d M Y, H:i T') : 'Date not recorded';
    }

    public function mutate(Model $record, User $user, string $version, string $action, ?string $id, ?string $body, ?bool $pinned = null, bool $requirePinned = false): Model
    {
        return DB::transaction(function () use ($record, $user, $version, $action, $id, $body, $pinned, $requirePinned) {
            $record = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey());
            abort_unless(hash_equals($this->version($record->notes), $version), 409,
                'Notes changed since you opened this page. Copy your draft, then refresh the page and try again.');
            $notes = $this->all($record->notes);
            if ($action === 'store') {
                if (count($notes) >= 50) {
                    throw ValidationException::withMessages(['body' => 'A record can have up to 50 notes.']);
                }
                $note = [
                    'id' => (string) Str::uuid(), 'body' => trim($body),
                    'author' => $user->name, 'user_id' => $user->id,
                    'datetime' => now()->toIso8601String(),
                ];
                if ($pinned) {
                    $note['pinned'] = true;
                }
                array_unshift($notes, $note);
            } else {
                $index = array_search($id, array_column($notes, 'id'), true);
                abort_if($index === false || ($requirePinned && empty($notes[$index]['pinned'])), 404);
                if ($action === 'destroy') {
                    array_splice($notes, $index, 1);
                } elseif ($action === 'pin') {
                    $notes[$index]['pinned'] = $pinned;
                } else {
                    $notes[$index]['body'] = trim($body);
                    $notes[$index]['edited_by'] = $user->name;
                    $notes[$index]['edited_at'] = now()->toIso8601String();
                }
            }
            $encoded = json_encode($notes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            if (strlen($encoded) > 60000) {
                throw ValidationException::withMessages(['body' => 'These notes exceed the record storage limit. Shorten the note and try again.']);
            }
            $record->update(['notes' => $encoded]);

            return $record;
        });
    }
}
