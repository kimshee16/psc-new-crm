<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Client;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecordEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_and_application_composers_prefill_the_linked_client_address(): void
    {
        $user = User::factory()->create();
        $client = Client::create([
            'client_id' => 8000, 'first_name' => 'Alex', 'surname' => 'Example',
            'email' => 'alex@example.test', 'mobile' => '', 'nationality' => '', 'current_location' => '',
            'admin_office' => 'Melbourne', 'primary_counsellor' => $user->name,
        ]);
        $application = Application::create([
            'client_id' => $client->id, 'category' => 'Study', 'primary_counsellor_id' => $user->id,
        ]);
        $this->actingAs($user)->get(route('clients.email', $client->client_id))->assertOk()->assertSee('alex@example.test');
        $this->get(route('applications.email', $application))->assertOk()->assertSee('alex@example.test');
        $this->get(route('applications.show', ['application' => $application, 'tab' => 'sent-emails']))
            ->assertOk()->assertSee(route('applications.email', $application));
    }

    public function test_preview_test_and_send_only_log_successful_record_delivery(): void
    {
        $user = User::factory()->create();
        $organisation = Organisation::create(['name' => 'Acme', 'created_by_user_id' => $user->id]);
        $organisation->contacts()->create(['name' => 'Alex', 'email' => 'alex@example.test']);
        $url = route('organisations.email', $organisation);
        $this->actingAs($user)->get($url)->assertOk()->assertSee('alex@example.test');

        $data = [
            'submission_id' => (string) Str::uuid(), 'subject' => 'Update for {record_name}',
            'body' => 'Hi {recipient_name}', 'to' => 'alex@example.test',
            'cc' => 'cc@example.test', 'bcc' => 'bcc@example.test',
        ];
        $this->postJson($url, ['intent' => 'preview'] + $data)->assertOk()
            ->assertJsonPath('subject', 'Update for Acme')->assertJsonPath('body', 'Hi Alex');
        $this->postJson($url, ['intent' => 'test'] + $data)->assertOk();
        $transport = Mail::getSymfonyTransport();
        $test = $transport->messages()->sole()->getOriginalMessage();
        $this->assertSame($user->email, $test->getTo()[0]->getAddress());
        $this->assertSame([], $test->getCc());
        $this->assertSame([], $test->getBcc());
        $this->assertDatabaseCount('record_emails', 0);

        $this->post($url, ['intent' => 'send', 'attachments' => [UploadedFile::fake()->createWithContent('update.txt', 'An update')]] + $data)
            ->assertSessionHasNoErrors()->assertRedirect($url);
        $message = $transport->messages()->last()->getOriginalMessage();
        $this->assertSame('bcc@example.test', $message->getBcc()[0]->getAddress());
        $this->assertSame('update.txt', $message->getAttachments()[0]->getFilename());
        $this->assertDatabaseHas('record_emails', [
            'record_type' => 'organisations', 'record_id' => $organisation->id,
            'recipients' => 'alex@example.test', 'subject' => 'Update for Acme', 'status' => 'sent',
        ]);
        $this->post($url, ['intent' => 'send'] + $data)->assertSessionHasErrors('send');
        $this->assertCount(2, $transport->messages());
        $this->get($url)->assertSee('Update for Acme')->assertDontSee('bcc@example.test');

        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
    }

    public function test_log_transport_cannot_send_or_create_history(): void
    {
        config(['mail.default' => 'log']);
        $user = User::factory()->create();
        $organisation = Organisation::create(['name' => 'Acme', 'created_by_user_id' => $user->id]);
        $this->actingAs($user)->postJson(route('organisations.email', $organisation), [
            'intent' => 'send', 'submission_id' => (string) Str::uuid(),
            'to' => 'alex@example.test', 'subject' => 'Update', 'body' => 'Hi Alex',
        ])->assertUnprocessable()->assertJsonValidationErrors('send');
        $this->assertDatabaseCount('record_emails', 0);
    }

    public function test_a_record_mailer_cannot_fall_back_to_logging_a_client_message(): void
    {
        config(['record-email.mailer' => 'failover', 'mail.mailers.failover.mailers' => ['array', 'log']]);
        $user = User::factory()->create();
        $organisation = Organisation::create(['name' => 'Acme', 'created_by_user_id' => $user->id]);
        $url = route('organisations.email', $organisation);
        $data = [
            'intent' => 'send', 'submission_id' => (string) Str::uuid(),
            'to' => 'alex@example.test', 'subject' => 'Update', 'body' => 'Hi Alex',
        ];
        $this->actingAs($user)->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('send');
        $this->assertDatabaseCount('record_emails', 0);

        config(['record-email.mailer' => 'array', 'mail.default' => 'log']);
        $this->post($url, $data)->assertRedirect($url)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('record_emails', ['status' => 'sent']);
        $this->assertSame('log', config('mail.default'));
    }
}
