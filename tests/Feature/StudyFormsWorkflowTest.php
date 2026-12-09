<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Client;
use App\Models\StudyIntake;
use App\Models\StudyIntakeVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudyFormsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_study_form_assignment_filters_the_picker_and_prevents_direct_sending(): void
    {
        $admin = User::factory()->create(['account_type' => 'Admin']);
        $client = Client::create([
            'client_id' => 6001, 'first_name' => 'Sam', 'surname' => 'Example', 'mobile' => '',
            'email' => 'sam@example.test', 'nationality' => '', 'current_location' => '',
            'admin_office' => 'Melbourne', 'primary_counsellor' => $admin->name,
        ]);
        $workflow = \App\Models\ApplicationWorkflow::create(['category' => 'Study', 'name' => 'Demo subtype']);
        $application = Application::create(['category' => 'Study', 'client_id' => $client->id,
            'primary_counsellor_id' => $admin->id, 'application_workflow_id' => $workflow->id]);
        $forms = route('applications.show', ['application' => $application, 'tab' => 'forms']);
        $configure = route('configuration.application-types.update');
        $this->actingAs($admin)->get(route('configuration', ['tab' => 'application-types']))
            ->assertOk()->assertSee('Study form templates');
        $this->patch($configure, ['mode' => 'type', 'category' => 'Study', 'tabs' => ['forms'],
            'study_form_templates_present' => '1', 'study_form_templates' => ['college']])->assertSessionHasNoErrors();
        $this->get($forms)->assertOk()->assertSee('College application')->assertDontSee('University/VET application');
        $send = route('applications.study-forms.prepare', $application);
        $this->from($forms)->post($send, ['template' => 'university'])->assertSessionHasErrors('template');
        $this->assertDatabaseCount('study_intakes', 0);

        $this->patch($configure, ['mode' => 'subtype', 'category' => 'Study', 'workflow_id' => $workflow->id,
            'study_form_templates_present' => '1', 'study_form_templates' => ['university']])->assertSessionHasNoErrors();
        $this->get($forms)->assertOk()->assertDontSee('College application')->assertSee('University/VET application');
        $this->post($send, ['template' => 'university'])->assertRedirect()->assertSessionHasNoErrors();
        $this->patch($configure, ['mode' => 'reset', 'category' => 'Study', 'workflow_id' => $workflow->id,
            'section' => 'study_form_templates'])->assertSessionHasNoErrors();
        $this->get($forms)->assertOk()->assertSee('College application')->assertDontSee('University/VET application');
    }

    public function test_the_composer_tracks_delivery_and_the_client_can_resume_and_resubmit(): void
    {
        $admin = User::factory()->create(['account_type' => 'Admin']);
        $client = Client::create([
            'client_id' => 6000, 'first_name' => 'Alex', 'surname' => 'Example', 'mobile' => '0400000000',
            'email' => 'alex@example.test', 'nationality' => '', 'current_location' => '', 'admin_office' => 'Melbourne',
            'primary_counsellor' => $admin->name,
        ]);
        $application = Application::create(['category' => 'Study', 'client_id' => $client->id, 'primary_counsellor_id' => $admin->id]);
        $forms = route('applications.show', ['application' => $application, 'tab' => 'forms']);
        $this->actingAs($admin)->get($forms)->assertOk()->assertSee('College application')->assertSee('University/VET application');
        $send = route('applications.study-forms.prepare', $application);
        $composer = $this->post($send, ['template' => 'college'])->assertRedirect()->headers->get('Location');
        $this->post($send, ['template' => 'university'])->assertRedirect();
        $this->assertDatabaseCount('study_intakes', 2);
        $intake = StudyIntake::where('template', 'college')->sole();
        [$link, $payload] = $this->email($composer, $client->email);
        $this->get($link)->assertNotFound();
        $this->post($composer, array_replace($payload, ['to' => 'wrong@example.test']))->assertSessionHasErrors('to');
        $this->post($composer, $payload)->assertRedirect($forms)->assertSessionHasNoErrors();
        $this->assertSame('Sent', $intake->fresh()->status());
        $this->assertSame($client->email, $intake->fresh()->sent_to);

        Auth::forgetGuards();
        $this->flushSession();
        $this->get($link)->assertOk()->assertSee('Alex Example')->assertSee('Timetable preference');
        $this->post($link, ['revision' => 0, 'intent' => 'draft', 'college' => 'Demo College', 'timetable' => ['AM', 'PM']])
            ->assertRedirect($link)->assertSessionHasNoErrors();
        $this->get($link)->assertOk()->assertSee('Demo College');
        $this->assertSame('In progress', $intake->fresh()->status());
        $this->post($link, ['revision' => 1, 'college' => 'Demo College', 'course' => 'Certificate'])
            ->assertRedirect($link)->assertSessionHasNoErrors();
        $this->get($link)->assertOk()->assertSee('Your responses have been submitted.')->assertDontSee('Certificate');
        $this->post($link, ['revision' => 2, 'course' => 'Unauthorised update'])->assertRedirect($link);
        $this->assertSame('Certificate', $intake->fresh()->answers['course']);

        $view = route('applications.study-forms.view', [$application, $intake]);
        $this->actingAs($admin)->get($view.'?version=1')->assertOk()->assertSee('Demo College')->assertDontSee('value="Certificate"', false);
        $this->get($view.'?export=print')->assertOk()->assertSee('Certificate');
        $word = $this->get($view.'?export=word')->assertDownload('study-form.docx');
        $zip = new \ZipArchive;
        $path = $word->baseResponse->getFile()->getPathname();
        $this->assertTrue($zip->open($path));
        $this->assertStringContainsString('Certificate', $zip->getFromName('word/document.xml'));
        $zip->close();
        unlink($path);

        $more = route('applications.email', ['recordId' => $application->id, 'study_form' => $intake->id, 'purpose' => 'more']);
        [, $followUp] = $this->email($more, $client->email);
        $this->post($more, $followUp)->assertRedirect($forms)->assertSessionHasNoErrors();
        $this->assertSame('In progress', $intake->fresh()->status());
        $this->get($link)->assertOk()->assertSee('Certificate');
        $this->post($link, ['revision' => 3, 'course' => 'Diploma'])->assertRedirect($link)->assertSessionHasNoErrors();
        $this->assertSame('Diploma', $intake->fresh()->answers['course']);
        $this->assertSame('Certificate', StudyIntakeVersion::where('study_intake_id', $intake->id)->where('version', 2)->sole()->answers['course']);
    }

    public function test_university_conditions_exclude_hidden_or_out_of_range_fields(): void
    {
        $form = app(\App\Support\PSC\StudyIntakeForm::class);
        $answers = $form->validated(\Illuminate\Http\Request::create('/', 'POST', [
            'children' => '1', 'child_count' => '2', 'child_2_name' => 'Second Child', 'child_3_name' => 'Hidden',
            'employment_count' => '1', 'job_1_current' => '1', 'job_1_to' => '2026-01-01',
            'school_status' => 'Incomplete', 'school_expected' => '2027-06', 'visited' => '0', 'visited_details' => 'Hidden',
        ]), 'university');
        $this->assertSame('Second Child', $answers['child_2_name']);
        $this->assertSame('2027-06', $answers['school_expected']);
        foreach (['child_3_name', 'job_1_to', 'visited_details'] as $key) {
            $this->assertArrayNotHasKey($key, $answers);
        }
    }

    public function test_word_export_links_the_university_signature_image(): void
    {
        $template = app(\App\Support\PSC\StudyIntakeForm::class);
        $response = app(\App\Support\PSC\StudyFormDocument::class)->word('University/VET application',
            $template->sections('university'), [
                'signature' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aO9sAAAAASUVORK5CYII=',
            ]);
        $path = $response->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path));
        $xml = simplexml_load_string($zip->getFromName('word/document.xml'));
        $xml->registerXPathNamespace('rel', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $this->assertSame('rId1', (string) $xml->xpath('//@rel:embed')[0]);
        $this->assertStringContainsString('media/signature.png', $zip->getFromName('word/_rels/document.xml.rels'));
        $this->assertSame("\x89PNG", substr($zip->getFromName('word/media/signature.png'), 0, 4));
        $zip->close();
        unlink($path);
    }

    private function email(string $composer, string $recipient): array
    {
        $form = $this->get($composer)->assertOk()->viewData('studyForm');
        preg_match('~https?://[^\s]+~', $form['body'], $matches);

        return [$matches[0], ['to' => $recipient, 'intent' => 'send', 'submission_id' => (string) Str::uuid(),
            'subject' => $form['subject'], 'body' => $form['body']]];
    }
}
