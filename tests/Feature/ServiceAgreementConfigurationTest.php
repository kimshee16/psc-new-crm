<?php

namespace Tests\Feature;

use App\Models\ApplicationWorkflow;
use App\Models\ServiceAgreementSetting;
use App\Models\ServiceAgreementTemplate;
use App\Models\ServiceAgreementTemplateVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServiceAgreementConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_templates_use_subtype_then_type_defaults_and_keep_previous_versions(): void
    {
        $admin = User::factory()->create(['account_type' => 'Admin']);
        $subtype = ApplicationWorkflow::create(['name' => '500 - Student', 'category' => 'Visa']);
        $fallback = ApplicationWorkflow::create(['name' => '485 - Temporary Graduate', 'category' => 'Visa']);
        $otherType = ApplicationWorkflow::create(['name' => 'Sponsor', 'category' => 'SBS']);
        $this->actingAs($admin)->get(route('configuration'))->assertOk()->assertSee('Service Agreements');
        $this->get(route('configuration.service-agreements'))->assertOk()->assertSee('Visa eligibility and strategy advice.');
        $defaults = [
            'name' => 'Visa default', 'category' => 'Visa', 'subheading' => 'Visa applications',
            'clauses' => '<p style="font-size:90px">Use <b>this</b> <u>clause</u>.</p><a href="https://example.test">Reference</a><script>alert(1)</script><a href="javascript:alert(1)">Unsafe</a>',
            'scope' => [['text' => 'Advice', 'included' => '1'], ['text' => 'Review']],
            'exclusions' => 'Example exclusions',
        ];
        $store = route('configuration.service-agreements.store');
        $this->post($store, $defaults)->assertRedirect()->assertSessionHasNoErrors();
        $typeDefault = ServiceAgreementTemplate::whereNull('application_workflow_id')->sole();
        $this->post($store, $defaults)->assertSessionHasErrors('application_workflow_id');
        $this->post($store, $defaults + ['application_workflow_id' => $otherType->id])
            ->assertSessionHasErrors('application_workflow_id');
        $this->post($store, array_replace($defaults, ['name' => 'Student', 'application_workflow_id' => $subtype->id]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $student = ServiceAgreementTemplate::defaultFor('Visa', $subtype->id);
        $this->assertSame('Student', $student->name);
        $this->assertSame($typeDefault->id, ServiceAgreementTemplate::defaultFor('Visa', $fallback->id)->id);
        $this->assertSame('<p>Use <b>this</b> <u>clause</u>.</p><a href="https://example.test">Reference</a>Unsafe',
            $student->currentVersion->content['clauses']);
        $this->assertFalse($student->currentVersion->content['scope'][1]['included']);

        $this->get(route('configuration.service-agreements', ['template' => $student]))
            ->assertOk()->assertSee('Save as version 2');
        $update = route('configuration.service-agreements.update', $student);
        $change = array_replace($defaults, [
            'name' => 'Student', 'application_workflow_id' => $subtype->id,
            'clauses' => '<p>Revised clauses</p>', 'current_version' => 1,
        ]);
        $this->patch($update, $change)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, $student->fresh()->version);
        $this->assertCount(3, ServiceAgreementTemplateVersion::all());
        $this->patch($update, $change)->assertSessionHasErrors('current_version');
        $this->post($store, array_replace($change, ['name' => 'Student with dependants', 'is_default' => '1']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse($student->fresh()->is_default);
        $this->assertSame('Student with dependants', ServiceAgreementTemplate::defaultFor('Visa', $subtype->id)->name);
    }

    public function test_global_settings_are_admin_only_and_save_costs_pdf_and_encrypted_bank_details(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['account_type' => 'Admin']);
        $staff = User::factory()->create(['account_type' => 'Counsellor']);
        $page = route('configuration.service-agreements', ['section' => 'global']);
        $guide = route('configuration.service-agreements.guide');
        $save = route('configuration.service-agreements.settings');
        $this->actingAs($staff)->get($page)->assertForbidden();
        $this->get($guide)->assertForbidden();
        $this->patch($save, [])->assertForbidden();
        $this->actingAs($admin)->get($page)->assertOk()->assertSee('OMARA-Consumer-Guide.pdf')->assertSee('Visa application charge');
        $this->get($guide)->assertDownload('OMARA-Consumer-Guide.pdf');
        $settings = ServiceAgreementSetting::findOrFail(1);
        $this->assertSame(14, $settings->values()['expiry_days']);
        $this->assertSame(3, $settings->values()['reminder_days']);
        $payload = [
            'subject' => 'Agreement', 'message' => 'Review your agreement.', 'expiry_days' => '20', 'reminder_days' => '4',
            'costs' => [
                ['name' => 'Visa fee', 'type' => 'linked', 'service_category' => 'government', 'included' => '1'],
                ['name' => 'Police check', 'type' => 'fixed', 'amount' => '57.50'],
            ],
            'bank_account' => ['name' => 'Example PSC', 'bsb' => '012-345', 'number' => '012345678'],
        ];
        $this->from($page)->patch($save, array_replace($payload, ['reminder_days' => '20']))
            ->assertRedirect($page)->assertSessionHasErrors('reminder_days')
            ->assertSessionMissing('_old_input.bank_account');
        $this->patch($save, $payload + [
            'guide' => new UploadedFile($settings->bundledGuide(), 'Updated-guide.pdf', 'application/pdf', null, true),
        ])->assertRedirect($page)->assertSessionHasNoErrors();
        $settings->refresh();
        $this->assertSame(5750, $settings->values()['costs'][1]['amount_cents']);
        $this->assertSame('012345678', $settings->bank_account['number']);
        $this->assertStringNotContainsString('012345678', $settings->getRawOriginal('bank_account'));
        Storage::disk('local')->assertExists($settings->guide_path);
        $this->get($page)->assertOk()->assertSee('Updated-guide.pdf');
        $this->get($guide)->assertDownload('OMARA-Consumer-Guide.pdf');
    }
}
