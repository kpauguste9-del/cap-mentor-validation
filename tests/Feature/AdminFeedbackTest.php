<?php

namespace Tests\Feature;

use App\Models\FeedbackImport;
use App\Models\FeedbackRecord;
use App\Models\MentorFeedback;
use App\Models\User;
use App\Services\Feedback\CsvReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminFeedbackTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->admin = User::factory()->withTwoFactor()->create();
        $this->admin->forceFill(['role' => 'administrateur'])->save();
        $this->teacher = User::factory()->create(['name' => 'Élodie Martin']);
    }

    private function preview(string $csv): FeedbackImport
    {
        $response = $this->actingAs($this->admin)->post('/admin/feedbacks/imports', ['file' => UploadedFile::fake()->createWithContent('retours.csv', $csv)])->assertRedirect();

        return FeedbackImport::findOrFail(basename($response->headers->get('Location')));
    }

    private function csv(): string
    {
        return "\xEF\xBB\xBFEmail;Commentaire;Source;Date;Note;Groupe;Cycle\n{$this->teacher->email};<b>Très clair</b>   et utile.;Élève;03/12/2026;4,5;Groupe A;Décembre\n";
    }

    public function test_admin_and_confirmed_two_factor_are_required(): void
    {
        $this->get('/admin/feedbacks')->assertRedirect('/login');
        $this->actingAs($this->teacher)->get('/admin/feedbacks')->assertForbidden();
        $this->post('/admin/feedbacks/imports')->assertForbidden();
        $without = User::factory()->create();
        $without->forceFill(['role' => 'administrateur'])->save();
        $this->actingAs($without)->get('/admin/feedbacks')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/feedbacks')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/feedbacks'));
    }

    public function test_french_csv_is_cleaned_encrypted_previewed_and_imported_without_api(): void
    {
        $batch = $this->preview($this->csv());
        $row = $batch->payload['rows'][0];
        $this->assertSame('Très clair et utile.', $row['content']);
        $this->assertSame('2026-12-03', $row['observed_on']);
        $this->assertSame(4.5, $row['rating']);
        $this->assertSame($this->teacher->id, $row['teacher_id']);
        $this->assertStringNotContainsString('Très clair', $batch->getRawOriginal('payload'));
        $this->assertDatabaseCount('feedback_records', 0);
        $this->post('/admin/feedbacks/imports/'.$batch->id.'/confirmer', ['selected' => [0], 'teachers' => [$this->teacher->id]])->assertRedirect();
        $record = FeedbackRecord::firstOrFail();
        $this->assertSame('Très clair et utile.', $record->content);
        $this->assertStringNotContainsString('Très clair', $record->getRawOriginal('content'));
        $this->assertSame([], $batch->fresh()->payload);
        $this->assertDatabaseCount('mentor_feedback', 0);
        $this->get('/admin/feedbacks')->assertInertia(fn (Assert $page) => $page->where('records.total', 1));
        Http::assertNothingSent();
    }

    public function test_duplicate_rows_and_reimports_do_not_duplicate_records(): void
    {
        $csv = $this->csv();
        $csv .= explode("\n", $csv)[1]."\n";
        $batch = $this->preview($csv);
        $payload = ['selected' => [0, 1], 'teachers' => [$this->teacher->id, $this->teacher->id]];
        $this->post('/admin/feedbacks/imports/'.$batch->id.'/confirmer', $payload)->assertRedirect();
        $this->assertSame(1, $batch->fresh()->inserted);
        $this->assertSame(1, $batch->fresh()->duplicates);
        $this->post('/admin/feedbacks/imports/'.$batch->id.'/confirmer', $payload)->assertConflict();
        $batch = $this->preview($this->csv());
        $this->post('/admin/feedbacks/imports/'.$batch->id.'/confirmer', ['selected' => [0], 'teachers' => [$this->teacher->id]])->assertRedirect();
        $this->assertSame(0, $batch->fresh()->inserted);
        $this->assertSame(1, $batch->fresh()->duplicates);
        $this->assertDatabaseCount('feedback_records', 1);
    }

    public function test_ambiguous_teacher_requires_manual_resolution_and_bad_dates_are_blocked(): void
    {
        User::factory()->create(['name' => 'Elodie Martin']);
        $batch = $this->preview("Professeur,Commentaire,Date\nÉlodie Martin,Très bien,31/02/2026\n");
        $row = $batch->payload['rows'][0];
        $this->assertNull($row['teacher_id']);
        $this->assertNotEmpty($row['issues']);
        $this->post('/admin/feedbacks/imports/'.$batch->id.'/confirmer', ['selected' => [0], 'teachers' => [$this->teacher->id]])->assertSessionHasErrors('selected');
        $batch = $this->preview("Professeur,Commentaire\nÉlodie Martin,Très bien\n");
        $this->post('/admin/feedbacks/imports/'.$batch->id.'/confirmer', ['selected' => [0], 'teachers' => [$this->teacher->id]])->assertRedirect();
        $this->assertDatabaseCount('feedback_records', 1);
    }

    public function test_windows_encoding_multiline_and_tab_delimiter_are_supported(): void
    {
        $text = "Courriel\tObservations\tOrigine\n{$this->teacher->email}\t\"L’élève comprend.\n Très utile !\"\tPôle pédagogique\n";
        $rows = app(CsvReader::class)->read(mb_convert_encoding($text, 'Windows-1252', 'UTF-8'))['rows'];
        $this->assertSame('L’élève comprend. Très utile !', $rows[0]['content']);
        $this->assertSame('pedagogique', $rows[0]['source']);
        $this->assertSame([], $rows[0]['issues']);
    }

    public function test_preview_is_private_expires_and_rejects_bad_headers(): void
    {
        $batch = $this->preview($this->csv());
        $other = User::factory()->withTwoFactor()->create();
        $other->forceFill(['role' => 'administrateur'])->save();
        $this->actingAs($other)->get('/admin/feedbacks/imports/'.$batch->id)->assertNotFound();
        $this->post('/admin/feedbacks/imports/'.$batch->id.'/confirmer', ['selected' => [0], 'teachers' => [$this->teacher->id]])->assertNotFound();
        $batch->forceFill(['created_at' => now()->subDays(2)])->save();
        $this->actingAs($this->admin)->get('/admin/feedbacks/imports/'.$batch->id)->assertGone();
        $this->post('/admin/feedbacks/imports', ['file' => UploadedFile::fake()->createWithContent('x.csv', "X;Y\na;b")])->assertSessionHasErrors('file');
    }

    public function test_feedback_only_guides_simulation_after_explicit_validation(): void
    {
        $batch = $this->preview($this->csv());
        $this->post('/admin/feedbacks/imports/'.$batch->id.'/confirmer', ['selected' => [0], 'teachers' => [$this->teacher->id]]);
        $record = FeedbackRecord::firstOrFail();
        $this->post('/admin/feedbacks/'.$record->id.'/valider', ['gesture' => 'etayage', 'setting' => 'Proposer un exemple concret pour vérifier la compréhension.'])->assertRedirect();
        $feedback = MentorFeedback::firstOrFail();
        $this->assertSame($this->teacher->id, $feedback->teacher_id);
        $this->assertSame($record->content, $feedback->observation);
        $this->assertSame($feedback->id, $record->fresh()->mentor_feedback_id);
        $this->post('/admin/feedbacks/'.$record->id.'/valider', ['gesture' => 'etayage', 'setting' => 'Un autre exemple de contexte.'])->assertConflict();
        Http::assertNothingSent();
    }

    public function test_sample_download_and_eef_documents_are_protected(): void
    {
        $this->actingAs($this->admin)->get('/admin/feedbacks/modele.csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->get('/admin/eef/absent.pdf')->assertNotFound();
        $this->actingAs($this->teacher)->get('/admin/feedbacks/modele.csv')->assertForbidden();
    }
}
