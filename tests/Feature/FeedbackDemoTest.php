<?php

namespace Tests\Feature;

use App\Models\FeedbackImport;
use App\Models\FeedbackRecord;
use App\Models\User;
use App\Services\Feedback\CsvReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class FeedbackDemoTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->folder = sys_get_temp_dir().'/feedback-demo-'.bin2hex(random_bytes(8));
        mkdir($this->folder, 0700);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function ods(int $count = 1): string
    {
        $path = $this->folder.'/feedback.ods';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $xml = '<office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0" xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"><office:body><office:spreadsheet><table:table table:name="Feuille1">';
        $xml .= '<table:table-row><table:table-cell><text:p>niveau</text:p></table:table-cell><table:table-cell><text:p>matieres</text:p></table:table-cell><table:table-cell><text:p>commentaire</text:p></table:table-cell><table:table-cell table:number-columns-repeated="100"/></table:table-row>';
        for ($i = 0; $i < $count; $i++) {
            $xml .= '<table:table-row><table:table-cell><text:p>Collège</text:p></table:table-cell><table:table-cell><text:p>Maths</text:p></table:table-cell><table:table-cell><text:p>Un <text:span>exemple</text:span> serait utile '.$i.'</text:p></table:table-cell></table:table-row>';
        }
        $xml .= '<table:table-row><table:table-cell table:number-columns-repeated="100"/></table:table-row>';
        $zip->addFromString('content.xml', $xml.'</table:table></office:spreadsheet></office:body></office:document-content>');
        $zip->close();

        return $path;
    }

    private function admin(): User
    {
        $admin = User::factory()->withTwoFactor()->create();
        $admin->forceFill(['role' => 'administrateur'])->save();
        $this->actingAs($admin);

        return $admin;
    }

    private function preview(string $csv): FeedbackImport
    {
        $response = $this->post('/admin/feedbacks/imports', ['file' => UploadedFile::fake()->createWithContent('retours.csv', $csv)])->assertRedirect();

        return FeedbackImport::findOrFail(basename($response->headers->get('Location')));
    }

    public function test_demo_command_is_repeatable_and_splits_csv_into_supported_batches(): void
    {
        $input = $this->ods(1001);
        $before = hash_file('sha256', $input);
        $arguments = ['input' => $input, '--output' => $this->folder.'/output'];
        $result = Artisan::call('cap:prepare-feedback-demo', $arguments);
        $this->assertSame(0, $result, Artisan::output());
        $this->artisan('cap:prepare-feedback-demo', $arguments)->assertSuccessful();
        $this->assertSame(3, User::where('is_feedback_demo', true)->count());
        $this->assertSame(0, User::where('role', 'administrateur')->count());
        $first = file_get_contents($this->folder.'/output/demo-feedbacks-001.csv');
        $rows = app(CsvReader::class)->read($first)['rows'];
        $this->assertCount(1000, $rows);
        $this->assertSame('Un exemple serait utile 0', $rows[0]['content']);
        $this->assertTrue($rows[0]['is_demo']);
        $this->assertNull($rows[0]['rating']);
        $this->assertNull($rows[0]['observed_on']);
        $this->assertSame([], $rows[0]['issues']);
        $this->assertStringStartsWith('DEMO_TEACHER_', $rows[0]['external_id']);
        $this->assertCount(1, app(CsvReader::class)->read(file_get_contents($this->folder.'/output/demo-feedbacks-002.csv'))['rows']);
        $this->assertSame($before, hash_file('sha256', $input));
        $this->assertDatabaseCount('feedback_records', 0);
        $this->admin();
        $batch = $this->preview($first);
        $teacher = $rows[0]['teacher_id'];
        $this->post('/admin/feedbacks/imports/'.$batch->id.'/confirmer', ['selected' => [0], 'teachers' => [$teacher]])->assertRedirect();
        $this->assertTrue(FeedbackRecord::firstOrFail()->is_demo);
        $this->get('/admin/feedbacks')->assertInertia(fn (Assert $page) => $page->where('records.data.0.is_demo', true));
        $this->assertDatabaseCount('mentor_feedback', 0);
        $real = User::factory()->create();
        $batch = $this->preview($first);
        $this->post('/admin/feedbacks/imports/'.$batch->id.'/confirmer', ['selected' => [0], 'teachers' => [$real->id]])->assertSessionHasErrors('selected');
        $this->assertDatabaseCount('feedback_records', 1);
        Http::assertNothingSent();
    }

    public function test_external_id_is_learned_after_confirmation_and_cannot_be_reassigned(): void
    {
        $this->admin();
        $teacher = User::factory()->create();
        $other = User::factory()->create();
        $csv = "Identifiant externe;Commentaire\n000123;Les explications sont trop rapides.\n";
        $batch = $this->preview($csv);
        $this->assertNull($batch->payload['rows'][0]['teacher_id']);
        $this->assertNull($teacher->fresh()->feedback_external_id);
        $this->post('/admin/feedbacks/imports/'.$batch->id.'/confirmer', ['selected' => [0], 'teachers' => [$teacher->id]])->assertRedirect();
        $this->assertSame('000123', $teacher->fresh()->feedback_external_id);
        $this->assertFalse(FeedbackRecord::firstOrFail()->is_demo);
        $this->assertSame($teacher->id, app(CsvReader::class)->read($csv)['rows'][0]['teacher_id']);
        $batch = $this->preview($csv);
        $this->post('/admin/feedbacks/imports/'.$batch->id.'/confirmer', ['selected' => [0], 'teachers' => [$other->id]])->assertSessionHasErrors('selected');
        $this->assertNull($other->fresh()->feedback_external_id);
        $this->post('/admin/feedbacks/imports/'.$batch->id.'/confirmer', ['selected' => [0], 'teachers' => [$teacher->id]])->assertRedirect();
        $this->assertSame(1, $batch->fresh()->duplicates);
        $this->assertDatabaseCount('feedback_records', 1);
        Http::assertNothingSent();
    }

    public function test_demo_download_requires_administrator_and_mfa(): void
    {
        $this->app->useStoragePath($this->folder.'/storage');
        $directory = storage_path('app/private/feedback-demo');
        mkdir($directory, 0700, true);
        file_put_contents($directory.'/demo-feedbacks-001.csv', "Identifiant externe;Commentaire\nDEMO_TEACHER_001;Exemple fictif\n");
        file_put_contents($directory.'/manifest.json', json_encode(['files' => ['demo-feedbacks-001.csv']]));
        file_put_contents($directory.'/demo-feedbacks-002.csv', 'Ancien lot non référencé');
        $url = '/admin/feedbacks/demo/demo-feedbacks-001.csv';
        $this->get($url)->assertRedirect('/login');
        $teacher = User::factory()->create();
        $this->actingAs($teacher)->get($url)->assertForbidden();
        $withoutMfa = User::factory()->create();
        $withoutMfa->forceFill(['role' => 'administrateur'])->save();
        $this->actingAs($withoutMfa)->get($url)->assertForbidden();
        $this->admin();
        $this->get($url)->assertOk()->assertDownload('demo-feedbacks-001.csv');
        $this->get('/admin/feedbacks/demo/manifest.json')->assertNotFound();
        $this->get('/admin/feedbacks/demo/demo-feedbacks-999.csv')->assertNotFound();
        $this->get('/admin/feedbacks/demo/demo-feedbacks-002.csv')->assertNotFound();
    }

    public function test_external_identity_does_not_match_an_unverified_teacher(): void
    {
        $teacher = User::factory()->unverified()->create();
        $teacher->forceFill(['feedback_external_id' => 'E-123'])->save();
        $row = app(CsvReader::class)->read("Identifiant externe;Commentaire\nE-123;Très clair\n")['rows'][0];
        $this->assertNull($row['teacher_id']);
    }

    public function test_demo_generation_refuses_production_and_invalid_sources_without_creating_accounts(): void
    {
        $this->artisan('cap:prepare-feedback-demo', ['input' => $this->folder.'/absent.ods'])->assertFailed();
        $this->assertDatabaseCount('users', 0);
        $this->app['env'] = 'production';
        $this->artisan('cap:prepare-feedback-demo', ['input' => $this->ods()])->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }
}
