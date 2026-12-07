<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ApplicationService;
use App\Models\ApplicationWorkflow;
use App\Models\Organisation;
use App\Models\ServiceCost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApplicationServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_cost_configuration_drives_new_services_and_preserves_saved_charges(): void
    {
        $admin = User::factory()->create(['account_type' => 'Admin']);
        $study = Application::create([
            'category' => 'Study', 'primary_counsellor_id' => $admin->id,
            'organisation_id' => Organisation::create(['name' => 'Test organisation'])->id,
        ]);
        $configuration = route('configuration', ['tab' => 'service-costs']);
        $store = route('applications.services.store', $study);
        $consultation = ServiceCost::query()->where('key', 'consultation')->sole();

        $this->actingAs($admin)->get($configuration)->assertOk()
            ->assertSeeInOrder(['Professional fees', 'Consultation', 'Third-party costs', 'Police clearance certificate']);
        $this->delete(route('configuration.service-costs.destroy', $consultation))->assertForbidden();
        $this->postJson($store, ['type' => 'consultation', 'duration' => 46])->assertJsonValidationErrors('duration');
        $this->postJson($store, ['type' => 'consultation', 'duration' => 45, 'discount' => 10])->assertOk();
        $savedConsultation = $study->services()->sole();
        $this->assertSame(7425, $savedConsultation->total_cents);

        $this->patch(route('configuration.service-costs.update', $consultation), [
            'name' => 'Initial consultation', 'amount' => '100',
        ])->assertRedirect($configuration);
        $this->postJson($store, ['type' => 'consultation', 'duration' => 60])->assertOk();
        $this->assertSame(10000, $study->services()->latest('id')->firstOrFail()->total_cents);
        $this->patchJson(route('applications.services.update', [$study, $savedConsultation]), [
            'type' => 'consultation', 'duration' => 60,
        ])->assertOk();
        $this->assertSame(11000, $savedConsultation->refresh()->total_cents);

        $this->post(route('configuration.service-costs.store'), [
            'group' => 'psc', 'name' => 'Document review', 'description_required' => '1',
        ])->assertRedirect($configuration);
        $cost = ServiceCost::query()->where('name', 'Document review')->sole();
        $this->assertNull($cost->amount_cents);
        $fields = ['type' => 'cost-'.$cost->id, 'amount' => '50.12'];
        $this->postJson($store, $fields)->assertJsonValidationErrors('description');
        $this->postJson($store, $fields + ['description' => 'File review'])->assertOk();
        $savedCost = $study->services()->latest('id')->firstOrFail();
        $this->delete(route('configuration.service-costs.destroy', $cost))->assertRedirect($configuration);
        $this->postJson($store, $fields + ['description' => 'File review'])->assertJsonValidationErrors('type');
        $this->patchJson(route('applications.services.update', [$study, $savedCost]),
            $fields + ['description' => 'Updated file review'])->assertOk();
        $this->get(route('applications.show', ['application' => $study, 'tab' => 'services']))
            ->assertOk()->assertSee('Updated file review')->assertSee('A$ 50.12');
    }

    public function test_gst_is_inclusive_and_only_managers_can_override_the_default(): void
    {
        $counsellor = User::factory()->create(['account_type' => 'Counsellor']);
        $admin = User::factory()->create(['account_type' => 'Admin']);
        $study = Application::create([
            'category' => 'Study',
            'primary_counsellor_id' => $counsellor->id,
            'secondary_counsellor_id' => $admin->id,
            'organisation_id' => Organisation::create(['name' => 'Test organisation'])->id,
        ]);

        $translation = ServiceCost::query()->where('key', 'translation')->sole();
        $this->assertSame('third-party', $translation->group);
        $this->assertSame(700, $translation->amount_cents);
        ServiceCost::query()->where('key', 'consultation')->update(['gst_enabled' => true]);

        $charge = ['type' => 'consultation', 'duration' => 60, 'apply_gst' => '0'];
        $this->actingAs($counsellor)->postJson(route('applications.services.store', $study), $charge)->assertOk();
        $service = $study->services()->sole();
        $this->assertTrue($service->details['gst_applies']);
        $this->assertSame(11000, $service->total_cents);
        $this->assertSame(1000, $service->gstCents());

        $this->actingAs($admin)->get(route('applications.show', ['application' => $study, 'tab' => 'services']))
            ->assertOk()->assertSee('Before GST A$ 100.00')->assertSee('Create Service Agreement');
        $this->patchJson(route('applications.services.update', [$study, $service]), $charge)->assertOk();
        $this->assertFalse($service->refresh()->details['gst_applies']);
        $this->assertSame(0, $service->gstCents());

        $legacy = $study->services()->create([
            'type' => 'consultation', 'details' => ['duration' => 60, 'rate' => 11000], 'total_cents' => 11000,
        ]);
        $this->actingAs($counsellor)->patchJson(route('applications.services.update', [$study, $legacy]), $charge)
            ->assertOk();
        $this->assertTrue($legacy->refresh()->details['gst_applies']);
        $this->assertSame(1000, $legacy->gstCents());
    }

    public function test_study_services_use_configured_rates_and_are_scoped_to_the_application(): void
    {
        $admin = User::factory()->create(['account_type' => 'Admin']);
        $study = Application::create([
            'category' => 'Study', 'primary_counsellor_id' => $admin->id,
            'organisation_id' => Organisation::create(['name' => 'Test organisation'])->id,
        ]);
        $otherStudy = Application::create(['category' => 'Study', 'primary_counsellor_id' => $admin->id]);
        $visa = Application::create(['category' => 'Visa', 'primary_counsellor_id' => $admin->id]);
        $workflow = ApplicationWorkflow::create(['category' => 'Visa', 'name' => '500 - Student Visa']);
        $workflow->visa_charges = [
            ['effective' => today()->subDay()->toDateString(), 'primary' => '2500.00', 'adult' => '1530.00'],
            ['effective' => today()->addDay()->toDateString(), 'primary' => '3000.00'],
        ];
        $workflow->save();

        $this->actingAs($admin);
        $store = route('applications.services.store', $study);
        $this->postJson($store, [
            'type' => 'visa', 'option' => array_key_first(ApplicationService::visaOptions()),
            'quantities' => ['adult' => 1], 'total_cents' => 1,
        ])->assertOk();
        $service = $study->services()->sole();
        $this->assertSame(403000, $service->total_cents);
        $this->patchJson(route('applications.services.update', [$otherStudy, $service]), ['type' => 'gsr'])->assertNotFound();
        $this->postJson(route('applications.services.store', $visa), ['type' => 'gsr'])->assertNotFound();
        $this->get(route('applications.show', ['application' => $study, 'tab' => 'services']))
            ->assertOk()->assertSee('A$ 4,030.00');

        $this->postJson($store, ['type' => 'gsr'])->assertOk();
        $this->postJson($store, ['type' => 'gsr'])->assertUnprocessable();
        $this->deleteJson(route('applications.services.destroy', [$study, $service]))->assertOk();
        $this->assertDatabaseMissing('application_services', ['id' => $service->id]);
    }

    public function test_oshc_screenshot_replacement_keeps_the_file_private(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['account_type' => 'Admin']);
        $study = Application::create(['category' => 'Study', 'primary_counsellor_id' => $admin->id]);
        $fields = [
            'type' => 'oshc', 'provider' => 'Allianz Care', 'cover' => 'Single',
            'starts' => '2027-02-05', 'ends' => '2027-06-05', 'amount' => '171.25',
        ];

        $this->actingAs($admin)->post(route('applications.services.store', $study),
            $fields + ['screenshot' => UploadedFile::fake()->image('cover.png')])->assertOk();
        $service = $study->services()->sole();
        $original = $service->screenshot;
        Storage::disk('local')->assertExists($original);

        $this->patch(route('applications.services.update', [$study, $service]), $fields)->assertOk();
        $this->assertSame($original, $service->refresh()->screenshot);
        $this->patch(route('applications.services.update', [$study, $service]),
            $fields + ['screenshot' => UploadedFile::fake()->image('replacement.png')])->assertOk();
        Storage::disk('local')->assertMissing($original)->assertExists($service->refresh()->screenshot);
        $url = route('applications.services.screenshot', [$study, $service]);
        $this->get($url)->assertDownload();
        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
    }
}
