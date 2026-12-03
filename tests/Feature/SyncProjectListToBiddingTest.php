<?php

use App\Console\Commands\SyncProjectListToBidding;
use App\Models\Project;
use App\Models\ProjectInformation;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Tests\BiddingTestCase;

pest()->extend(BiddingTestCase::class)->in(__FILE__);

beforeEach(function (): void {
    app(Kernel::class)->registerCommand(new SyncProjectListToBidding);
});

it('previews linked projects without changing bidding and applies project list details when requested', function () {
    $bidding = ProjectInformation::query()->create([
        'project_id' => 'BID-SYNC-001',
        'project_code' => 'SME',
        'project_name' => 'Old bidding project name',
        'procuring_entity' => 'Old agency',
        'approved_budget_contract_abc' => '1000.00',
        'contract_amount' => '900.00',
        'reference_no' => 'OLD-REFERENCE',
        'status' => 'Draft',
    ]);
    $project = Project::query()->create([
        'project_information_id' => $bidding->getKey(),
        'project_code' => 'PROJECT-2026-001',
        'project_name' => 'Updated project name',
        'ref_no' => 'REF-2026-001',
        'agency' => 'Department of Education',
        'ABC' => '2500.00',
        'contract_amount' => '2300.00',
        'start_date' => '2026-11-01',
        'end_date' => '2027-02-01',
    ]);

    Artisan::call('projects:sync-bidding-from-project-list');

    expect($bidding->fresh()->project_name)->toBe('Old bidding project name');

    Artisan::call('projects:sync-bidding-from-project-list', ['--apply' => true]);

    expect($bidding->fresh()->project_name)->toBe($project->project_name)
        ->and($bidding->fresh()->reference_no)->toBe($project->ref_no)
        ->and($bidding->fresh()->procuring_entity)->toBe($project->agency)
        ->and($bidding->fresh()->approved_budget_contract_abc)->toBe('2500.00')
        ->and($bidding->fresh()->contract_amount)->toBe('2300.00')
        ->and($bidding->fresh()->start_date?->toDateString())->toBe('2026-11-01')
        ->and($bidding->fresh()->end_date?->toDateString())->toBe('2027-02-01');
});
