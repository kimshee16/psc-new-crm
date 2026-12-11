<?php

namespace Tests\Feature;

use App\Models\AgentFeeSetting;
use App\Models\Application;
use App\Models\ApplicationWorkflow;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgentFeeConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_configures_fees_and_existing_service_amounts_stay_fixed(): void
    {
        $super = User::factory()->create(['account_type' => 'Super Admin']);
        $admin = User::factory()->create(['account_type' => 'Admin']);
        $client = Client::create(['client_id' => 7400, 'first_name' => 'Test', 'surname' => 'Client',
            'email' => 'client@example.test', 'mobile' => '', 'nationality' => '', 'current_location' => '',
            'admin_office' => 'Melbourne', 'primary_counsellor' => $admin->name]);
        $workflow = ApplicationWorkflow::create(['category' => 'Visa', 'name' => 'Subclass 500']);
        $application = Application::create(['category' => 'Visa', 'application_workflow_id' => $workflow->id,
            'primary_counsellor_id' => $admin->id, 'client_id' => $client->id]);
        $page = route('configuration.agent-fees');
        $update = route('configuration.agent-fees.update');
        $payload = [
            'version' => 0, 'types' => ['Visa' => '110.00'],
            'subtypes' => [$workflow->id => ['amount' => '200.00', 'variations' => [
                ['name' => 'Onshore', 'amount' => '155.25'], ['name' => 'Overseas'],
            ]]],
        ];
        $this->actingAs($admin)->get($page)->assertForbidden();
        $this->patch($update, $payload)->assertForbidden();
        $this->actingAs($super)->get($page.'?edit=1')->assertOk()->assertSee('Add Variation')->assertSee('Subclass 500');
        $duplicate = $payload;
        $duplicate['subtypes'][$workflow->id]['variations'][1]['name'] = 'onshore';
        $this->from($page.'?edit=1')->patch($update, $duplicate)
            ->assertSessionHasErrors('subtypes.'.$workflow->id.'.variations.1.name');
        $this->patch($update, $payload)->assertRedirect($page)->assertSessionHasNoErrors();
        $this->get($page)->assertOk()->assertSee('Onshore')->assertSee('A$ 155.25');
        $this->assertSame([
            'amount' => 20000,
            'variations' => [['name' => 'Onshore', 'amount' => 15525], ['name' => 'Overseas', 'amount' => 11000]],
        ], AgentFeeSetting::forApplication($application));

        $store = route('applications.services.store', $application);
        $this->actingAs($admin)->get(route('applications.show', ['application' => $application, 'tab' => 'services']))
            ->assertOk()->assertSee('Fee variation');
        $this->postJson($store, ['type' => 'agent', 'amount' => '180.00', 'agent_fee_variation' => 'Unknown'])
            ->assertUnprocessable()->assertJsonValidationErrors('agent_fee_variation');
        $this->postJson($store, ['type' => 'agent', 'amount' => '180.00', 'agent_fee_variation' => 'Onshore'])->assertOk();
        $service = $application->services()->sole();
        $this->assertSame(18000, $service->total_cents);

        $this->actingAs($super)->patch($update, ['version' => 1, 'types' => ['Visa' => '300.00'],
            'subtypes' => [$workflow->id => ['variations' => [['name' => 'Overseas', 'amount' => '240.00']]]]])
            ->assertRedirect($page)->assertSessionHasNoErrors();
        $this->assertSame(['amount' => 24000, 'variations' => []], AgentFeeSetting::forApplication($application));
        $this->assertSame(18000, $service->refresh()->total_cents);
        $this->assertSame('Onshore', $service->details['agent_fee_variation']);
        $this->actingAs($admin)->patchJson(route('applications.services.update', [$application, $service]),
            ['type' => 'agent', 'amount' => '180.00', 'agent_fee_variation' => 'Onshore'])->assertOk();
    }
}
