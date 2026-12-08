<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Client;
use App\Models\StudyIntake;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class StudyIntakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_client_can_submit_and_staff_can_correct_a_study_intake(): void
    {
        $admin = User::factory()->create(['account_type' => 'Admin']);
        $client = Client::create([
            'client_id' => 5000, 'first_name' => 'Alex', 'surname' => 'Example', 'mobile' => '0400000000',
            'email' => 'alex@example.test', 'nationality' => '', 'current_location' => '', 'admin_office' => 'Melbourne',
            'primary_counsellor' => $admin->name,
        ]);
        $application = Application::create(['category' => 'Study', 'client_id' => $client->id, 'primary_counsellor_id' => $admin->id]);
        $forms = route('applications.show', ['application' => $application, 'tab' => 'forms']);
        $link = null;
        Event::listen(MessageSent::class, function (MessageSent $event) use (&$link): void {
            $link = trim(last(explode("\n\n", $event->message->getTextBody())));
        });

        $this->actingAs($admin)->get($forms)->assertOk()->assertSee('Send form');
        $this->post(route('applications.study-intake.send', $application))->assertRedirect($forms)->assertSessionHasNoErrors();
        $this->assertNotNull($link);
        Auth::forgetGuards();
        $this->flushSession();
        $this->get(strtok($link, '?'))->assertForbidden();
        $this->get($link)->assertOk()->assertSee('Alex')->assertHeader('Cache-Control', 'no-store, private');
        $this->from($link)->post($link, ['student_visa' => '1', 'usi' => 'short'])
            ->assertRedirect($link)->assertSessionHasErrors('usi');
        $this->post($link, [
            'first_name' => 'Alexandra', 'student_visa' => '0', 'usi' => 'ignored', 'same_mobile' => '1',
            'mobile' => '0400000000', 'goals' => 'Study in Australia.',
        ])->assertRedirect($link)->assertSessionHasNoErrors();
        $this->get($link)->assertOk()->assertSee('Your responses have been submitted.')->assertDontSee('Alexandra');
        $this->post($link, ['goals' => 'Duplicate submission'])->assertRedirect($link);

        $intake = StudyIntake::firstOrFail();
        $this->assertArrayNotHasKey('usi', $intake->answers);
        $this->assertSame('0400000000', $intake->answers['au_mobile']);
        $this->assertSame('Alex', $client->fresh()->first_name);
        $this->assertStringNotContainsString('Alexandra', $intake->getRawOriginal('answers'));

        $this->actingAs($admin)->get(route('applications.study-forms.view', [$application, $intake]))
            ->assertOk()->assertSee('Alexandra');
        $this->patch(route('applications.study-intake.correct', $application), [
            'first_name' => 'Alexandra', 'goals' => 'Complete a diploma.',
        ])->assertRedirect($forms)->assertSessionHasNoErrors();
        $notes = json_decode($application->fresh()->notes, true);
        $this->assertCount(1, $notes);
        $this->assertSame($intake->goals_note_id, $notes[0]['id']);
        $this->assertSame('Study goals: Complete a diploma.', $notes[0]['body']);
    }
}
