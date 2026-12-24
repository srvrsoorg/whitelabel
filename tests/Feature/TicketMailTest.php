<?php

namespace Tests\Feature;

use App\Mail\Admin\Ticket\CustomerReplied;
use App\Mail\User\Ticket\TicketAnswered;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class TicketMailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ann;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = User::factory()->create(['role' => 'administrator', 'email' => 'admin@example.com']);
        User::factory()->create(['role' => 'administrator']);
        $this->ann = User::factory()->create(['name' => 'Ann', 'email' => 'ann@example.com']);
        $this->ticket = $this->ann->tickets()->create(['title' => 'My domain', 'department' => 'x']);
    }

    private function answer(array $data)
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson("/api/admin/tickets/{$this->ticket->id}/reply", $data);
    }

    private function write(array $data)
    {
        Sanctum::actingAs($this->ann);

        return $this->postJson("/api/user/tickets/{$this->ticket->id}/reply", $data);
    }

    public function test_the_customer_hears_of_an_answer(): void
    {
        $this->answer(['reply' => "Open your server.\nThen add it."])->assertOk();

        Mail::assertQueued(TicketAnswered::class, function (TicketAnswered $mail) {
            $html = $mail->render();

            return $mail->hasTo('ann@example.com') && $mail->hasSubject("New answer to your ticket #{$this->ticket->id}")
                && str_contains($html, "Open your server.<br>\nThen add it.") && str_contains($html, url("/tickets/{$this->ticket->id}"));
        });
        Mail::assertQueuedCount(1);
    }

    public function test_the_first_administrator_hears_of_a_reply(): void
    {
        $this->write(['reply' => 'It still fails.'])->assertOk();

        Mail::assertQueued(CustomerReplied::class, function (CustomerReplied $mail) {
            $html = $mail->render();

            return $mail->hasTo('admin@example.com') && str_contains($html, 'It still fails.') && str_contains($html, 'ann@example.com')
                && str_contains($html, url("/admin/tickets/{$this->ticket->id}"));
        });
        Mail::assertQueuedCount(1);
    }

    /** A customer's text must not become a link, a picture or HTML in the administrator's mailbox. */
    public function test_what_a_person_wrote_stays_text(): void
    {
        $this->write(['reply' => "<b>x</b><script>y</script>\n\n[Click](https://bad.example)\n\n![p](https://bad.example/p.png)\n# Big"])->assertOk();

        $html = Mail::queued(CustomerReplied::class)->sole()->render();
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
        $this->assertStringContainsString('[Click](https://bad.example)', $html);
        foreach (['<script>', 'href="https://bad.example', 'src="https://bad.example', '<h1>Big'] as $bad) {
            $this->assertStringNotContainsString($bad, $html);
        }
    }

    public function test_an_answer_with_only_a_picture(): void
    {
        Storage::fake('public');
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        Sanctum::actingAs($this->admin);
        $this->post("/api/admin/tickets/{$this->ticket->id}/reply", ['attachment' => new UploadedFile($path, 'a.png', null, null, true)], ['Accept' => 'application/json'])->assertOk();

        $this->assertStringContainsString('The answer has a picture.', Mail::queued(TicketAnswered::class)->sole()->render());
    }

    public function test_refused_replies_send_nothing(): void
    {
        $this->answer([])->assertUnprocessable();
        $this->ticket->update(['status' => 'closed']);
        $this->answer(['reply' => 'x'])->assertStatus(500);
        $this->write(['reply' => 'x'])->assertStatus(500);
        Mail::assertNothingQueued();
    }

    public function test_a_reply_is_kept_when_no_email_can_go_out(): void
    {
        Mail::shouldReceive('to')->twice()->andThrow(new RuntimeException('No queue.'));

        $this->answer(['reply' => 'one'])->assertOk();
        $this->write(['reply' => 'two'])->assertOk();

        $this->assertSame(['one', 'two'], $this->ticket->replies()->pluck('reply')->all());
    }

    public function test_a_panel_without_a_logo_shows_its_name(): void
    {
        config(['app.title' => 'Demo Hosting']);
        $answer = $this->ticket->replies()->create(['reply' => 'x']);

        view()->share('logo', null);
        $html = (new TicketAnswered($answer))->render();
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('Demo Hosting', $html);

        view()->share('logo', 'https://panel.example.com/storage/icon/a.png');
        $this->assertStringContainsString('src="https://panel.example.com/storage/icon/a.png"', (new TicketAnswered($answer))->render());
    }
}
