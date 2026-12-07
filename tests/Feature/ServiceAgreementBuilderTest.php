<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ApplicationWorkflow;
use App\Models\Client;
use App\Models\MigrationAgent;
use App\Models\ServiceAgreement;
use App\Models\ServiceAgreementTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServiceAgreementBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_build_and_review_a_draft_using_the_applications_live_fees(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['account_type' => 'Admin']);
        $workflow = ApplicationWorkflow::create(['category' => 'Visa', 'name' => '500 - Student']);
        $client = Client::create([
            'client_id' => 5000, 'first_name' => 'Alex', 'surname' => 'Example', 'mobile' => '0412345678',
            'email' => 'alex@example.test', 'dob' => '1990-01-01', 'nationality' => '', 'current_location' => '',
            'admin_office' => 'Melbourne', 'overseas_address' => '100 Overseas Road', 'primary_counsellor' => $admin->name,
        ]);
        $application = Application::create([
            'category' => 'Visa', 'client_id' => $client->id, 'visa_subclass' => '500 - Student',
            'application_workflow_id' => $workflow->id, 'primary_counsellor_id' => $admin->id,
            'migration_agent_id' => $admin->id,
        ]);
        $page = route('applications.agreement.builder.edit', $application);
        $update = route('applications.agreement.builder.update', $application);
        $this->actingAs($admin)->get(route('applications.show', $application))->assertOk()->assertSee('Create Service Agreement');
        $this->get($page)->assertOk()->assertSee('Ask an admin')->assertSee('Open Services tab');
        $this->post(route('applications.agreement.builder.store', $application))->assertSessionHasErrors('application');

        $path = 'signatures/agent.png';
        Storage::disk('local')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aO9sAAAAASUVORK5CYII='));
        $agent = MigrationAgent::create(['first_name' => 'Test', 'last_name' => 'Agent', 'registration_number' => '1234567',
            'email' => 'agent@example.test', 'signature_path' => $path, 'user_id' => $admin->id]);
        $template = ServiceAgreementTemplate::create(['name' => 'Visa default', 'category' => 'Visa', 'version' => 1, 'is_default' => true]);
        $template->currentVersion()->create(['version' => 1, 'content' => [
            'clauses' => '<p>Approved clauses fixture</p>', 'scope' => [['text' => 'Template advice', 'included' => true]],
        ]]);
        $this->postJson(route('applications.services.store', $application), ['type' => 'government', 'name' => 'Visa charge', 'amount' => '25'])->assertOk();
        $this->postJson(route('applications.services.store', $application), ['type' => 'agent', 'amount' => '110'])->assertOk();

        $this->post(route('applications.agreement.builder.store', $application))->assertRedirect($page.'?stage=1')->assertSessionHasNoErrors();
        $this->post(route('applications.agreement.builder.store', $application))->assertRedirect($page.'?stage=1');
        $agreement = ServiceAgreement::sole();
        $this->get($page)->assertOk()->assertSee('Alex')->assertSee('1234567');
        $this->patch($update, ['stage' => 1, 'revision' => 1, 'agent_id' => $agent->id,
            'dependants' => [['name' => 'Minor client', 'dob' => '2020-01-01', 'minor' => '1']]])
            ->assertRedirect($page.'?stage=2')->assertSessionHasNoErrors();
        $this->patch($update, ['stage' => 2, 'revision' => 2, 'scope' => [['text' => 'Scoped advice', 'included' => '1']]])
            ->assertRedirect($page.'?stage=3')->assertSessionHasNoErrors();
        $this->get($page.'?stage=3')->assertOk()->assertSee('A$ 25.00 (estimate)');
        $this->patch($update, ['stage' => 3, 'revision' => 3, 'included' => [0, 3]])
            ->assertRedirect($page.'?stage=4')->assertSessionHasNoErrors();
        $this->get($page.'?stage=4')->assertOk()->assertSee('A$ 82.00');
        $payment = ['stage' => 4, 'revision' => 4, 'instalments' => [
            ['milestone' => 'date', 'due_date' => '2027-01-15', 'professional' => '110', 'disbursement' => '82'],
        ]];
        $this->patch($update, $payment)->assertRedirect($page.'?stage=5')->assertSessionHasNoErrors();
        $this->patch($update, $payment)->assertSessionHasErrors('revision');
        $this->get($page.'?stage=5')->assertOk()->assertSee('Approved clauses fixture')->assertSee('Scoped advice')
            ->assertSee('On 15 January 2027')->assertSee('Signer capacity required.');
        $this->patch($update, ['stage' => 5, 'revision' => 5])->assertRedirect($page.'?stage=6')->assertSessionHasNoErrors();
        $this->get($page.'?stage=6')->assertOk()->assertSee('DocuSign delivery is unavailable');
        $this->patch($update, ['stage' => 6, 'revision' => 6, 'subject' => 'Test draft', 'message' => 'Draft body'])
            ->assertRedirect($page.'?stage=6')->assertSessionHasNoErrors();
        $this->assertSame('Draft', $agreement->fresh()->status);
        $this->assertSame('Test draft', $agreement->fresh()->draft['email']['subject']);
        $this->assertDatabaseHas('service_agreement_events', ['service_agreement_id' => $agreement->id, 'event' => 'reviewed']);
    }
}
