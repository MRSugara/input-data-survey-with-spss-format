<?php

namespace Tests\Feature;

use App\Livewire\DataEntry;
use App\Livewire\QuestionEditor;
use App\Livewire\RespondentManager;
use App\Livewire\Results;
use App\Livewire\ScaleManager;
use App\Livewire\SurveyIndex;
use App\Livewire\TeamManager;
use App\Models\Survey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TeamTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Survey $survey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['name' => 'Pemilik']);
        $this->actingAs($this->owner);

        $this->survey = Survey::create(['name' => 'Survei Pemilik']);
        $question = $this->survey->questions()->create(['position' => 1, 'text' => 'Setuju?']);
        $question->options()->createMany([['position' => 1, 'label' => 'Ya'], ['position' => 2, 'label' => 'Tidak']]);
        $this->survey->respondents()->create(['name' => 'Responden A']);
    }

    /** Halaman dan unduhan yang butuh hak mengelola. */
    private function managePages(): array
    {
        return [
            route('surveys.questions', $this->survey),
            route('surveys.scales', $this->survey),
            route('surveys.respondents', $this->survey),
            route('surveys.results', $this->survey),
            route('surveys.export', $this->survey),
            route('surveys.report', $this->survey),
            route('surveys.spss', [$this->survey, 'sav']),
        ];
    }

    public function test_each_account_only_sees_its_own_surveys(): void
    {
        $this->assertSame($this->owner->id, $this->survey->user_id);

        $stranger = User::factory()->create();
        $this->actingAs($stranger);
        Survey::create(['name' => 'Survei Orang Lain']);

        Livewire::test(SurveyIndex::class)->assertSee('Survei Orang Lain')->assertDontSee('Survei Pemilik');

        // Survei orang lain tidak bisa dibuka lewat alamat langsung maupun lewat aksi Livewire.
        foreach ([...$this->managePages(), route('surveys.entry', $this->survey), route('surveys.team', $this->survey)] as $url) {
            $this->get($url)->assertNotFound();
        }

        foreach ([QuestionEditor::class, ScaleManager::class, RespondentManager::class, Results::class, DataEntry::class, TeamManager::class] as $component) {
            Livewire::test($component, ['survey' => $this->survey])->assertNotFound();
        }

        Livewire::test(SurveyIndex::class)->call('rename', $this->survey->id, 'Dibajak')->assertNotFound();
        Livewire::test(SurveyIndex::class)->call('delete', $this->survey->id)->assertNotFound();
        $this->assertSame('Survei Pemilik', $this->survey->fresh()->name);
    }

    public function test_entry_member_can_only_use_the_input_screen(): void
    {
        $member = User::factory()->create(['email' => 'anggota@example.com', 'name' => 'Anggota']);

        Livewire::test(TeamManager::class, ['survey' => $this->survey])
            ->set('email', 'tidak-ada@example.com')->call('add')->assertHasErrors('email')
            ->set('email', $this->owner->email)->call('add')->assertHasErrors('email')
            ->set('email', 'Anggota@Example.com')->set('role', 'entry')->call('add')->assertHasNoErrors()
            ->assertSee('Anggota');

        $this->assertSame('entry', $this->survey->roleFor($member));

        $this->actingAs($member);
        Livewire::test(SurveyIndex::class)->assertSee('Survei Pemilik')->assertSee('dibagikan oleh Pemilik')->assertDontSee('Ganti nama');

        $this->get(route('surveys.entry', $this->survey))->assertOk()->assertSee('Input')->assertDontSee('Hasil');

        foreach ([...$this->managePages(), route('surveys.team', $this->survey)] as $url) {
            $this->get($url)->assertForbidden();
        }

        foreach ([QuestionEditor::class, ScaleManager::class, RespondentManager::class, Results::class, TeamManager::class] as $component) {
            Livewire::test($component, ['survey' => $this->survey])->assertForbidden();
        }

        // Aksi mengelola ditolak walau dipanggil langsung.
        Livewire::test(SurveyIndex::class)->call('delete', $this->survey->id)->assertNotFound();
        $this->assertNotNull($this->survey->fresh());

        // Menginput boleh, dan tercatat siapa yang menginput.
        $question = $this->survey->questions()->with('options')->first();
        $respondent = $this->survey->respondents()->first();

        Livewire::test(DataEntry::class, ['survey' => $this->survey])
            ->call('save', $respondent->id, [['q' => $question->id, 'type' => 'option', 'option' => $question->options[0]->id]])
            ->assertHasNoErrors();

        $this->assertSame($member->id, $respondent->response->user_id);
    }

    public function test_two_people_entering_the_same_survey(): void
    {
        $member = User::factory()->create(['name' => 'Anggota']);
        $this->survey->members()->attach($member, ['role' => 'entry']);

        $question = $this->survey->questions()->with('options')->first();
        $respondent = $this->survey->respondents()->first();
        $yes = [['q' => $question->id, 'type' => 'option', 'option' => $question->options[0]->id]];
        $no = [['q' => $question->id, 'type' => 'option', 'option' => $question->options[1]->id]];

        // Pemilik membuka responden; anggota melihat tanda "sedang diisi".
        Livewire::test(DataEntry::class, ['survey' => $this->survey])->call('claim', $respondent->id);

        $this->actingAs($member);
        $memberScreen = Livewire::test(DataEntry::class, ['survey' => $this->survey]);
        $status = $memberScreen->instance()->status();
        $this->assertSame([$respondent->id => 'Pemilik'], $status['locks']);
        $this->assertSame([], $status['done']);

        // Anggota tetap mengisi dan menyimpan lebih dulu.
        $memberScreen->call('save', $respondent->id, $yes, true)->assertHasNoErrors();
        $this->assertSame($member->id, $respondent->response->user_id);

        // Pemilik, yang membukanya saat masih kosong, tidak menimpa diam-diam.
        $this->actingAs($this->owner);
        $ownerScreen = Livewire::test(DataEntry::class, ['survey' => $this->survey]);
        $result = $ownerScreen->instance()->save($respondent->id, $no, true);

        $this->assertSame('Anggota', $result['conflict']['by']);
        $this->assertSame($question->options[0]->id, $respondent->response->answers()->value('option_id'));

        // Setelah diberi tahu, pemilik boleh menimpa dengan sengaja.
        $result = $ownerScreen->instance()->save($respondent->id, $no, false);
        $this->assertArrayNotHasKey('conflict', $result);
        $this->assertSame($question->options[1]->id, $respondent->response->answers()->value('option_id'));
        $this->assertSame($this->owner->id, $respondent->response()->first()->user_id);

        // Layar lain melihat responden itu sudah terinput, tanda dilepas, dan responden baru ikut muncul.
        $new = $this->survey->respondents()->create(['name' => 'Responden B']);
        $status = $ownerScreen->instance()->status($respondent->id);

        $this->assertSame([$respondent->id], $status['done']);
        $this->assertSame([], $status['locks']);
        $this->assertSame([$new->id], array_column($status['respondents'], 'id'));

        // Tanda "sedang diisi" hilang sendiri kalau tidak diperbarui.
        $ownerScreen->instance()->claim($new->id);
        $this->actingAs($member);
        $this->assertNotEmpty($memberScreen->instance()->status()['locks']);
        $this->travel(2)->minutes();
        $this->assertSame([], $memberScreen->instance()->status()['locks']);
    }

    public function test_manager_member_can_manage_but_not_own(): void
    {
        $manager = User::factory()->create(['email' => 'pengelola@example.com']);

        Livewire::test(TeamManager::class, ['survey' => $this->survey])
            ->set('email', 'pengelola@example.com')->set('role', 'manager')->call('add')->assertHasNoErrors();

        $this->actingAs($manager);

        foreach ([...$this->managePages(), route('surveys.entry', $this->survey)] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('surveys.team', $this->survey))->assertForbidden();
        Livewire::test(TeamManager::class, ['survey' => $this->survey])->assertForbidden();
        Livewire::test(SurveyIndex::class)->call('rename', $this->survey->id, 'Diganti')->assertNotFound();
        $this->assertSame('Survei Pemilik', $this->survey->fresh()->name);
    }

    public function test_owner_changes_roles_and_removes_members(): void
    {
        $member = User::factory()->create(['email' => 'anggota@example.com']);
        $team = Livewire::test(TeamManager::class, ['survey' => $this->survey])->set('email', 'anggota@example.com')->call('add');

        $team->call('changeRole', $member->id, 'manager');
        $this->assertSame('manager', $this->survey->roleFor($member));

        $team->call('changeRole', $member->id, 'owner');
        $this->assertSame('manager', $this->survey->roleFor($member));

        $team->call('remove', $member->id);
        $this->assertNull($this->survey->roleFor($member));

        $this->actingAs($member);
        $this->get(route('surveys.entry', $this->survey))->assertNotFound();
    }
}
