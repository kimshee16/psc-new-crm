<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Client;
use App\Models\Lead;
use App\Models\RolePrivilege;
use App\Models\User;
use App\Support\PSC\RecordNotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecordNotesTest extends TestCase
{
    use RefreshDatabase;

    private function records(User $user): array
    {
        $client = Client::create([
            'client_id' => 8000 + Client::count(), 'first_name' => 'Notes', 'surname' => 'Client',
            'email' => 'notes@example.test', 'mobile' => '', 'nationality' => '', 'current_location' => '',
            'admin_office' => 'Melbourne', 'primary_counsellor' => $user->name,
        ]);
        $lead = Lead::create([
            'lead_id' => 9000 + Lead::count(), 'client_id' => $client->id, 'assigned_user_id' => $user->id,
            'assigned_name' => $user->name, 'assigned_office_code' => 'MEL', 'assigned_office' => 'Melbourne',
            'assignment_reason' => 'Test', 'form_type' => 'contact_us', 'source' => 'Contact us',
            'first_name' => 'Notes', 'email' => 'notes@example.test', 'phone_country_code' => '+61',
            'phone_number' => '', 'mobile' => '', 'nationality' => '', 'current_location' => '', 'submitted_at' => now(),
        ]);
        $application = Application::create(['client_id' => $client->id, 'category' => 'Study', 'primary_counsellor_id' => $user->id]);

        return ["/clients/{$client->client_id}/notes" => $client,
            "/leads/{$lead->lead_id}/notes" => $lead,
            "/applications/{$application->id}/notes" => $application];
    }

    public function test_all_modules_support_inline_notes_and_trusted_metadata_without_record_edit_mode(): void
    {
        $user = User::factory()->create(['account_type' => 'Counsellor']);
        $records = $this->records($user);
        $this->actingAs($user);
        foreach ($records as $url => $record) {
            $record->refresh();
            $owner = $record;
            $owner->update(['notes' => "Legacy first line\n\nLegacy second paragraph"]);
            $version = hash('sha256', $owner->notes);
            $this->postJson($url, ['version' => $version, 'body' => "Newest\n<script>alert(1)</script>",
                'author' => 'Impersonated author', 'datetime' => '2000-01-01', 'status' => 'Finalised'])
                ->assertOk()->assertJsonPath('html', fn ($html) => str_contains($html, '&lt;script&gt;') && ! str_contains($html, '<script>alert(1)</script>'));
            $saved = app(RecordNotes::class)->all($owner->fresh()->notes);
            $this->assertCount(2, $saved);
            $this->assertSame($user->name, $saved[0]['author']);
            $this->assertSame($user->id, $saved[0]['user_id']);
            $this->assertSame("Legacy first line\n\nLegacy second paragraph", $saved[1]['body']);
            $this->assertSame('Author not recorded', $saved[1]['author']);
            $this->assertSame($record->status, $record->fresh()->status);
            $originalTime = $saved[0]['datetime'];
            $this->patchJson($url.'/'.$saved[0]['id'], [
                'version' => hash('sha256', $owner->fresh()->notes), 'body' => "Edited\nMultiline",
            ])->assertOk();
            $edited = app(RecordNotes::class)->all($owner->fresh()->notes);
            $this->assertSame($originalTime, $edited[0]['datetime']);
            $this->assertSame($user->name, $edited[0]['edited_by']);
            $this->assertSame("Edited\nMultiline", $edited[0]['body']);
            $this->deleteJson($url.'/'.$saved[0]['id'], ['version' => hash('sha256', $owner->fresh()->notes)])->assertOk();
            $this->assertCount(1, app(RecordNotes::class)->all($owner->fresh()->notes));
        }
    }

    public function test_existing_record_access_rules_protect_every_notes_action(): void
    {
        $owner = User::factory()->create(['account_type' => 'Counsellor']);
        $other = User::factory()->create(['account_type' => 'Counsellor']);
        $records = $this->records($owner);
        foreach ($records as $url => $record) {
            $this->postJson($url, ['version' => hash('sha256', ''), 'body' => 'Denied'])->assertUnauthorized();
        }
        $this->actingAs($other);
        foreach ($records as $url => $record) {
            foreach (['postJson', 'patchJson', 'deleteJson'] as $method) {
                $response = $this->$method($url.($method === 'postJson' ? '' : '/not-a-note'), ['version' => hash('sha256', ''), 'body' => 'Denied']);
                $this->assertContains($response->status(), [403, 404]);
            }
            $this->assertNull($record->fresh()->notes);
        }
    }

    public function test_client_notes_permission_is_independent_of_profile_edit_access(): void
    {
        $counsellor = User::factory()->create(['account_type' => 'Counsellor']);
        $records = $this->records($counsellor);
        $notesUrl = array_key_first($records);
        $profileUrl = str($notesUrl)->beforeLast('/notes')->toString();
        RolePrivilege::create([
            'account_type' => 'Counsellor', 'permissions' => ['clients.view'],
            'record_scope' => 'existing', 'notes_access' => 'write',
        ]);

        $this->actingAs($counsellor)->get($profileUrl)->assertOk()
            ->assertSee('Add Note')->assertViewHas('isEditing', false);
        $this->post($profileUrl.'/edit')->assertForbidden();
        $this->postJson($notesUrl, ['version' => hash('sha256', ''), 'body' => 'Inline note'])->assertOk();

        $admin = User::factory()->create(['account_type' => 'Super Admin']);
        $this->actingAs($admin)->get($profileUrl)->assertOk()
            ->assertSee('Edit note')->assertViewHas('isEditing', false);
        $client = $records[$notesUrl]->fresh();
        $note = app(RecordNotes::class)->all($client->notes)[0];
        $this->patchJson($notesUrl.'/'.$note['id'], [
            'version' => hash('sha256', $client->notes), 'body' => 'Updated inline',
        ])->assertOk();

        $edited = app(RecordNotes::class)->all($client->fresh()->notes)[0];
        $this->assertSame($counsellor->name, $edited['author']);
        $this->assertSame($admin->name, $edited['edited_by']);
    }

    public function test_stale_notes_and_invalid_input_cannot_overwrite_saved_notes(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        foreach ($this->records($user) as $url => $record) {
            $owner = $record;
            $owner->update(['notes' => null]);
            $version = hash('sha256', '');
            $this->postJson($url, ['version' => $version, 'body' => 'Saved'])->assertOk();
            $this->postJson($url, ['version' => $version, 'body' => 'Stale draft'])->assertConflict();
            $currentVersion = hash('sha256', $owner->fresh()->notes);
            $this->postJson($url, ['version' => $currentVersion, 'body' => " \n "])->assertUnprocessable();
            $this->postJson($url, ['version' => $currentVersion, 'body' => str_repeat('a', 10001)])->assertUnprocessable();
            $this->patchJson($url.'/not-a-note', ['version' => $currentVersion, 'body' => 'Unknown'])->assertNotFound();
            $this->assertCount(1, app(RecordNotes::class)->all($owner->fresh()->notes));
        }
    }

    public function test_legacy_client_notes_sort_by_creation_time_and_keep_author_and_line_breaks(): void
    {
        $user = User::factory()->create();
        $records = $this->records($user);
        $client = reset($records);
        $client->update(['notes' => json_encode([
            ['body' => "Older\nParagraph", 'author' => 'Original author', 'datetime' => '2026-10-01 10:00:00'],
            ['body' => 'Newest note', 'author' => 'Another author', 'datetime' => '2026-10-02 10:00:00'],
            ['body' => 'Undated note'],
        ])]);
        $response = $this->actingAs($user)->get('/clients/'.$client->client_id)->assertOk();
        $response->assertSeeInOrder(['Newest note', 'Older', 'Undated note'])->assertSee('Original author')
            ->assertSee('Add Note')->assertDontSee('Save changes');
        $this->assertSame("Older\nParagraph", app(RecordNotes::class)->all($client->notes)[1]['body']);
    }

    public function test_application_notes_collate_on_the_client_and_only_pinned_client_notes_are_shared(): void
    {
        $user = User::factory()->create(['account_type' => 'Counsellor']);
        $records = $this->records($user);
        $client = reset($records);
        $application = end($records);
        $sibling = Application::create(['client_id' => $client->id, 'category' => 'Visa', 'primary_counsellor_id' => $user->id]);
        $clientUrl = '/clients/'.$client->client_id;
        $applicationUrl = '/applications/'.$application->id;
        $siblingUrl = '/applications/'.$sibling->id;
        $empty = hash('sha256', '');
        $notes = app(RecordNotes::class);
        $this->actingAs($user);
        $this->postJson($clientUrl.'/notes', ['version' => $empty, 'body' => 'Client-only draft'])->assertOk();
        $this->postJson($applicationUrl.'/notes', ['version' => $empty, 'body' => 'First application only'])->assertOk();
        $this->get($clientUrl)->assertOk()->assertSee('Client-only draft')->assertSee('First application only')->assertSee('Open in application');
        $this->get($applicationUrl)->assertOk()->assertSee('First application only')->assertDontSee('Client-only draft');
        $this->get($siblingUrl)->assertOk()->assertDontSee('First application only');
        $clientNote = $notes->all($client->refresh()->notes)[0];
        $this->patchJson($clientUrl.'/notes/'.$clientNote['id'], [
            'version' => $notes->version($client->notes), 'pinned' => true,
        ])->assertOk();
        $this->get($siblingUrl)->assertOk()->assertSee('Client-only draft');
        $this->patchJson($siblingUrl.'/notes/'.$clientNote['id'], [
            'version' => $notes->version($client->refresh()->notes), 'source' => 'client', 'body' => 'Shared edit',
        ])->assertOk();
        $appNote = $notes->all($application->refresh()->notes)[0];
        $this->patchJson($clientUrl.'/notes/'.$appNote['id'], [
            'version' => $notes->version($application->notes), 'source' => 'application:'.$application->id,
            'body' => 'Application edit from client',
        ])->assertOk();
        $this->get($applicationUrl)->assertOk()->assertSee('Application edit from client')->assertSee('Shared edit');
        $this->patchJson($clientUrl.'/notes/'.$clientNote['id'], [
            'version' => $notes->version($client->refresh()->notes), 'pinned' => false,
        ])->assertOk();
        $this->get($siblingUrl)->assertOk()->assertDontSee('Shared edit');
        $this->get($clientUrl)->assertOk()->assertSee('Shared edit');
    }

    public function test_linked_lead_notes_follow_application_sharing_and_tab_rules(): void
    {
        $user = User::factory()->create(['account_type' => 'Counsellor']);
        [$client, $lead, $application] = array_values($this->records($user));
        $notes = app(RecordNotes::class);
        $clientUrl = route('clients.show', $client->client_id);
        $leadUrl = route('leads.show', $lead->lead_id);
        $applicationUrl = route('applications.show', $application);
        $leadLink = route('leads.show', ['leadId' => $lead->lead_id, 'tab' => 'notes']).'#leads-'.$lead->lead_id.'-notes';

        $this->actingAs($user)->get($leadUrl)->assertOk()
            ->assertSeeInOrder(['>Notes</a>', '>Details</a>', 'data-note-editor open'], false);
        $this->get($leadUrl.'?tab=details')->assertOk()->assertDontSee('data-record-notes', false);
        $this->postJson($leadUrl.'/notes', ['version' => $notes->version(null), 'body' => 'Lead-only case history'])->assertOk();
        $this->assertNull($client->refresh()->notes);
        $this->get($clientUrl)->assertOk()->assertSee('Lead-only case history')->assertSee('Open in lead')->assertSee($leadLink, false);
        $this->get($applicationUrl)->assertOk()->assertDontSee('Lead-only case history');

        $leadNote = $notes->all($lead->refresh()->notes)[0];
        $this->patchJson($clientUrl.'/notes/'.$leadNote['id'], [
            'version' => $notes->version($lead->notes), 'source' => 'lead:'.$lead->id, 'body' => 'Updated lead history',
        ])->assertOk();
        $this->get($leadUrl)->assertOk()->assertSee('Updated lead history');

        $this->postJson($clientUrl.'/notes', ['version' => $notes->version(null), 'body' => 'Client profile note'])->assertOk();
        $this->get($leadUrl)->assertOk()->assertDontSee('Client profile note');
        $clientNote = $notes->all($client->refresh()->notes)[0];
        $this->patchJson($clientUrl.'/notes/'.$clientNote['id'], [
            'version' => $notes->version($client->notes), 'pinned' => true,
        ])->assertOk();
        $this->get($leadUrl)->assertOk()->assertSee('Client profile note');
        $this->patchJson($leadUrl.'/notes/'.$clientNote['id'], [
            'source' => 'client', 'version' => $notes->version($client->refresh()->notes), 'body' => 'Edited from lead',
        ])->assertOk();
        $this->get($clientUrl)->assertOk()->assertSee('Edited from lead')->assertSee('data-note-new-pin', false);
        $this->postJson($clientUrl.'/notes', [
            'version' => $notes->version($client->refresh()->notes), 'body' => 'Pinned at creation', 'pinned' => true,
        ])->assertOk();
        $this->get($leadUrl)->assertOk()->assertSee('Pinned at creation');
        $this->get($applicationUrl)->assertOk()->assertSee('Pinned at creation');
        $this->postJson($leadUrl.'/notes', [
            'version' => $notes->version($lead->refresh()->notes), 'body' => 'Invalid lead pin', 'pinned' => true,
        ])->assertForbidden();
    }

    public function test_application_summary_cannot_overwrite_notes_saved_independently(): void
    {
        $user = User::factory()->create();
        $records = $this->records($user);
        $application = end($records);
        $owner = $application;
        $this->actingAs($user)->postJson('/applications/'.$application->id.'/notes', ['version' => hash('sha256', ''), 'body' => 'Keep this note'])->assertOk();
        $stored = $owner->fresh()->notes;
        $this->assertNotEmpty($stored);
        $this->patch('/applications/'.$application->id, [
            'status' => 'In Progress', 'priority' => 'H', 'primary_counsellor_id' => $user->id,
            'notes' => 'Stale full-record form value',
        ])->assertSessionHasNoErrors();
        $this->assertSame($stored, $owner->fresh()->notes);
        $this->assertNull($application->client->fresh()->notes);
    }
}
