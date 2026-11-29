<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\Application;
use App\Models\ProposalBreak;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateProposalBreaksTableTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 申請の休憩がある申請を消すと、up() が付けた application_id の外部キーが申請の休憩も消すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_deleting_application_deletes_proposal_breaks(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);
        $proposalBreak = ProposalBreak::factory()->create(['application_id' => $application->id, 'break_in' => '12:30:00', 'break_out' => '13:30:00']);

        $application->delete();

        $this->assertDatabaseMissing('proposal_breaks', ['id' => $proposalBreak->id]);
    }

    /**
     * break_out を渡さずに申請の休憩を作ろうとすると、up() が break_out を空にできないカラムにしたため例外になることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_proposal_break_out_is_required(): void
    {
        $user = User::factory()->create(['admin_status' => false]);
        $application = Application::factory()->create(['user_id' => $user->id, 'date' => '2026-06-01']);

        $this->assertThrows(
            fn () => ProposalBreak::create(['application_id' => $application->id, 'break_in' => '12:30:00']),
            QueryException::class,
            "Field 'break_out' doesn't have a default value"
        );
    }
}
