<?php

use App\Models\BiddingDocument;
use App\Models\Company;
use App\Models\Lot;
use App\Models\MmcPplSourceLink;
use App\Models\PplForm;
use App\Models\Project;
use App\Models\ProjectInformation;
use App\Models\ProjectLifecycleTrack;
use App\Models\ProjectLot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\FinancialPlanTestCase;

pest()->extend(FinancialPlanTestCase::class)->in(__FILE__);

/** @return array{company: Company, project: Project, bidding: ProjectInformation, legacyLot: Lot, biddingLot: ProjectLot, owner: User} */
function lifecycleRecords(string $legacyLotName = '2', string $biddingLotNumber = 'Lot 2'): array
{
    $company = Company::query()->firstOrCreate(['code' => 'MMC'], ['name' => 'Metro-Mobilia', 'is_active' => true]);
    $owner = User::factory()->create(['role' => 'user', 'username' => fake()->unique()->userName()]);
    $owner->assignRole(Role::findOrCreate('user', 'web'));
    $owner->companies()->attach($company);
    $project = Project::query()->create([
        'company_id' => $company->company_id,
        'project_name' => 'SME Lifecycle Package', 'project_code' => 'SME-2026', 'ref_no' => 'LC-'.fake()->unique()->numerify('####'),
        'agency' => 'Department of Education', 'contract_amount' => '500.00', 'ABC' => '600.00', 'status' => 'Implementation',
    ]);
    $bidding = ProjectInformation::query()->create([
        'company_id' => $company->company_id,
        'project_id' => (string) $project->project_id, 'project_code' => 'SME-2026', 'project_name' => 'SME Lifecycle Package',
        'procuring_entity' => 'Department of Education', 'approved_budget_contract_abc' => '700.00', 'status' => 'Awarded',
        'contract_amount' => '500.00',
    ]);
    $project->forceFill(['project_information_id' => $bidding->getKey()])->save();
    $legacyLot = Lot::query()->create(['project_id' => $project->project_id, 'lot_name' => $legacyLotName, 'contract_no' => 'LC-LOT-2']);
    $biddingLot = ProjectLot::query()->create(['project_id' => $bidding->getKey(), 'lot_no' => $biddingLotNumber]);

    return compact('company', 'project', 'bidding', 'legacyLot', 'biddingLot', 'owner');
}

function startLifecycleTracking(array $records, array $overrides = []): TestResponse
{
    return test()->post(route('operations.lifecycle.store'), array_replace([
        'project_id' => $records['project']->project_id,
        'bidding_id' => $records['bidding']->getKey(),
        'legacy_lot_id' => $records['legacyLot']->getKey(),
        'bidding_lot_id' => $records['biddingLot']->getKey(),
        'owner_user_id' => $records['owner']->user_id,
        'next_action' => 'Confirm delivery schedule',
        'next_action_due_at' => now()->addDays(3)->format('Y-m-d H:i:s'),
    ], $overrides));
}

function lifecycleEvidenceDocument(ProjectInformation $bidding, string $name): BiddingDocument
{
    return BiddingDocument::query()->create([
        'project_information_id' => $bidding->getKey(),
        'display_name' => $name,
        'original_name' => $name.'.pdf',
        'stored_name' => fake()->uuid().'.pdf',
        'storage_disk' => 'local',
        'storage_path' => 'lifecycle/'.fake()->uuid().'.pdf',
        'mime_type' => 'application/pdf',
        'extension' => 'pdf',
        'file_size' => 1024,
        'uploaded_at' => now(),
    ]);
}

it('renders the lifecycle overview without the removed summary cards or a duplicate project master', function () {
    $records = lifecycleRecords();
    $this->signInBiddingUser();

    $this->get(route('operations.lifecycle.index'))
        ->assertOk()
        ->assertSee('Operations Bidding & Project Lifecycle', false)
        ->assertDontSee('Bidding opportunities')
        ->assertDontSee('Active bids')
        ->assertDontSee('Awarded bidding lots')
        ->assertDontSee('Project values')
        ->assertDontSee('Data-backed signals')
        ->assertSee('Project List status stays authoritative')
        ->assertSee('SME Lifecycle Package');

    expect(Project::query()->count())->toBe(1)
        ->and(ProjectLifecycleTrack::query()->count())->toBe(0);
});

it('shows ongoing delivery as Implementation when bidding is Awarded', function () {
    $records = lifecycleRecords();
    $records['project']->update(['status' => 'Ongoing']);
    $this->signInBiddingUser();
    startLifecycleTracking($records)->assertRedirect();
    $track = ProjectLifecycleTrack::query()->sole();

    $this->get(route('operations.lifecycle.index', ['stage' => 'Implementation']))
        ->assertOk()
        ->assertSee('SME Lifecycle Package')
        ->assertSee('Bidding: Awarded')
        ->assertDontSee('Status discrepancy');
    $this->get(route('operations.lifecycle.show', $track))
        ->assertOk()
        ->assertSee('Implementation')
        ->assertDontSee('Status discrepancy');
});

it('shows billing and partial delivery on a legacy bidding track with a verified project link', function () {
    $records = lifecycleRecords();
    $project = $records['project'];
    $project->update(['company_id' => null, 'status' => 'Ongoing']);
    $this->signInBiddingUser();
    $this->post(route('operations.lifecycle.store'), ['bidding_id' => $records['bidding']->getKey()])
        ->assertRedirect()->assertSessionHasNoErrors();
    $track = ProjectLifecycleTrack::query()->sole();
    $track->update(['project_id' => null, 'scope_key' => 'bidding:'.$records['bidding']->getKey()]);

    DB::table('deliveries')->insert([
        ['delivery_id' => 1, 'project_id' => $project->project_id, 'dr_no' => 'DR-001', 'status' => 'accepted'],
        ['delivery_id' => 2, 'project_id' => $project->project_id, 'dr_no' => 'DR-002', 'status' => 'pending'],
    ]);
    DB::table('delivery_billing_records')->insert(['delivery_id' => 1, 'status' => 'for_billing']);

    $this->get(route('operations.lifecycle.show', $track))
        ->assertViewHas('operationalStatus', 'For Billing')
        ->assertSeeTextInOrder([
            'Stage history', 'Entry', 'Completed', 'Preparation', 'Submitted', 'Evaluation', 'Awarded',
            'Contract Processing', 'Implementation', 'Delivery', '1 of 2 delivery receipts completed',
            'Billing', '1 for billing', '0 billed', 'Completed', 'Upcoming', 'Recorded events', 'Tracking started',
        ]);

    expect($track->fresh()->project_id)->toBeNull()
        ->and($track->events()->count())->toBe(1);
});

it('shows the current Project List stage when bidding is still Draft', function (string $projectStatus, string $expectedStage) {
    $records = lifecycleRecords();
    $records['project']->update(['status' => $projectStatus]);
    $records['bidding']->update(['status' => 'Draft']);
    $this->signInBiddingUser();
    startLifecycleTracking($records)->assertRedirect();
    $track = ProjectLifecycleTrack::query()->sole();
    $track->update(['current_stage' => 'Preparation']);

    $this->get(route('operations.lifecycle.index'))
        ->assertOk()
        ->assertSee($expectedStage)
        ->assertSee($projectStatus)
        ->assertSee('Status discrepancy')
        ->assertSee('Bidding: Draft')
        ->assertSee('Project #'.$records['project']->project_id);
    $this->get(route('operations.lifecycle.show', $track))
        ->assertOk()
        ->assertSee('Effective stage follows Project List status.')
        ->assertSee('Status discrepancy');

    expect($track->fresh()->current_stage)->toBe('Preparation')
        ->and($records['project']->fresh()->status)->toBe($projectStatus)
        ->and($records['bidding']->fresh()->status)->toBe('Draft');
})->with([
    ['Implementation', 'Implementation'],
    ['Delivered', 'Delivery'],
    ['Completed', 'Completed'],
]);

it('shows a bidding-only record without a placeholder or guessed project link', function () {
    $records = lifecycleRecords();
    $records['project']->update(['project_information_id' => null]);
    Project::query()->create([
        'project_name' => 'Another project', 'project_code' => 'OTHER', 'ref_no' => 'OTHER-2026',
        'agency' => 'Department of Education', 'contract_amount' => '100.00', 'ABC' => '100.00', 'status' => 'Completed',
    ]);
    $records['bidding']->update(['status' => 'Draft']);
    $this->signInBiddingUser();

    $this->get(route('operations.lifecycle.index'))
        ->assertOk()
        ->assertSee('Preparation')
        ->assertSee('Bidding: Draft')
        ->assertDontSee('Unlinked');

    expect(ProjectLifecycleTrack::query()->count())->toBe(0)
        ->and($records['project']->fresh()->project_information_id)->toBeNull();
});

it('shows both source links when searching by a Project List reference before tracking starts', function () {
    $records = lifecycleRecords();
    $this->signInBiddingUser();

    $response = $this->get(route('operations.lifecycle.index', ['search' => $records['project']->ref_no]));

    $response->assertOk()
        ->assertSee('href="'.route('projects.show', $records['project']).'"', false)
        ->assertSee('href="'.route('project.bidding.show', $records['bidding']).'"', false);
    expect($response->viewData('records')->total())->toBe(1);
});

it('filters by the displayed operational stage and keeps bidding status separate', function () {
    $records = lifecycleRecords();
    $records['bidding']->update(['status' => 'Draft']);
    $this->signInBiddingUser();
    startLifecycleTracking($records)->assertRedirect();

    $this->get(route('operations.lifecycle.index', [
        'stage' => 'Implementation', 'bidding_status' => 'Draft', 'operational_status' => 'Implementation', 'link' => 'linked',
    ]))->assertOk()->assertSee('SME Lifecycle Package')->assertSee('Status discrepancy');

    $this->get(route('operations.lifecycle.index', ['stage' => 'Preparation']))
        ->assertOk()->assertDontSee('SME Lifecycle Package');
});

it('searches exact bidding and Project List references without changing statuses', function () {
    $records = lifecycleRecords();
    $records['bidding']->update(['reference_no' => 'BID-REF-2026']);
    $this->signInBiddingUser();
    startLifecycleTracking($records)->assertRedirect();

    $this->get(route('operations.lifecycle.index', ['search' => 'BID-REF-2026']))
        ->assertOk()->assertSee('SME Lifecycle Package')
        ->assertSee('BID-REF-2026');
    $this->get(route('operations.lifecycle.index', ['search' => $records['project']->ref_no]))
        ->assertOk()->assertSee('SME Lifecycle Package');
});

it('requires Operations confirmation of exact historical identifiers and audits the durable link', function () {
    $records = lifecycleRecords();
    $records['project']->update(['project_information_id' => null]);
    $this->signInBiddingUser();

    $this->get(route('operations.lifecycle.reconcile'))
        ->assertOk()->assertSee('One exact candidate')->assertSee('SME Lifecycle Package');
    $this->post(route('operations.lifecycle.reconcile.confirm'), [
        'bidding_id' => $records['bidding']->getKey(), 'project_id' => $records['project']->project_id,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect((int) $records['project']->fresh()->project_information_id)->toBe((int) $records['bidding']->getKey())
        ->and($records['project']->fresh()->status)->toBe('Implementation');
    $this->assertDatabaseHas('project_award_events', [
        'project_information_id' => $records['bidding']->getKey(),
        'project_id' => $records['project']->project_id, 'event_type' => 'source_link_confirmed',
    ]);
    $this->post(route('operations.lifecycle.reconcile.confirm'), [
        'bidding_id' => $records['bidding']->getKey(), 'project_id' => $records['project']->project_id,
    ])->assertRedirect();
    expect(DB::table('project_award_events')->where('event_type', 'source_link_confirmed')->count())->toBe(1);
});

it('reconciles an existing bidding-only lot track without losing its lot or stage history', function () {
    $records = lifecycleRecords();
    $records['project']->update(['project_information_id' => null]);
    $this->signInBiddingUser();
    $this->post(route('operations.lifecycle.store'), [
        'bidding_id' => $records['bidding']->getKey(), 'bidding_lot_id' => $records['biddingLot']->getKey(),
    ])->assertRedirect()->assertSessionHasNoErrors();
    $track = ProjectLifecycleTrack::query()->sole();
    $originalStage = $track->current_stage;

    $this->post(route('operations.lifecycle.reconcile.confirm'), [
        'bidding_id' => $records['bidding']->getKey(), 'project_id' => $records['project']->project_id,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($track->fresh()->project_id)->toBe($records['project']->project_id)
        ->and($track->fresh()->bidding_lot_id)->toBe($records['biddingLot']->getKey())
        ->and($track->fresh()->current_stage)->toBe($originalStage)
        ->and($track->fresh()->scope_key)->toContain('project:'.$records['project']->project_id);
    $this->assertDatabaseHas('project_lifecycle_events', [
        'project_lifecycle_track_id' => $track->getKey(), 'event_type' => 'source_link_confirmed',
    ]);
});

it('rejects guessed historical links and keeps ambiguous candidates for manual review', function () {
    $records = lifecycleRecords();
    $records['project']->update(['project_information_id' => null]);
    $second = Project::query()->create([
        'company_id' => $records['company']->company_id,
        'project_name' => 'Another project', 'project_code' => 'SME-2026', 'ref_no' => 'ANOTHER-2026',
        'agency' => 'Department of Education', 'contract_amount' => '100.00', 'ABC' => '100.00', 'status' => 'Pending',
    ]);
    $unrelated = Project::query()->create([
        'company_id' => $records['company']->company_id,
        'project_name' => 'Unrelated project', 'project_code' => 'UNRELATED', 'ref_no' => 'UNRELATED-2026',
        'agency' => 'Department of Education', 'contract_amount' => '100.00', 'ABC' => '100.00', 'status' => 'Pending',
    ]);
    $this->signInBiddingUser();

    $this->get(route('operations.lifecycle.reconcile'))->assertOk()->assertSee('Needs review — multiple candidates');
    $this->post(route('operations.lifecycle.reconcile.confirm'), [
        'bidding_id' => $records['bidding']->getKey(), 'project_id' => $unrelated->project_id,
    ])->assertSessionHasErrors('project_id');
    expect($records['project']->fresh()->project_information_id)->toBeNull()
        ->and($second->fresh()->project_information_id)->toBeNull()
        ->and(DB::table('project_award_events')->where('event_type', 'source_link_confirmed')->count())->toBe(0);
});

it('finds an exact reference number and ignores a similar project title', function () {
    $records = lifecycleRecords();
    $records['project']->update(['project_information_id' => null]);
    $records['bidding']->update([
        'project_id' => 'BID-UNRELATED', 'project_code' => null, 'reference_no' => $records['project']->ref_no,
    ]);
    Project::query()->create([
        'company_id' => $records['company']->company_id,
        'project_name' => 'SME Lifecycle Package', 'project_code' => 'OTHER', 'ref_no' => 'OTHER-REF',
        'agency' => 'Department of Education', 'contract_amount' => '100.00', 'ABC' => '100.00', 'status' => 'Pending',
    ]);
    $this->signInBiddingUser();

    $this->get(route('operations.lifecycle.reconcile'))
        ->assertOk()->assertSee('One exact candidate')
        ->assertSee('reference_no');
});

it('automatically links a uniquely identified MMC project during bidding registration without advancing status', function () {
    $company = Company::query()->firstOrCreate(['code' => 'MMC'], ['name' => 'Metro-Mobilia', 'is_active' => true]);
    $project = Project::query()->create([
        'company_id' => $company->company_id, 'project_name' => 'Existing Implementation',
        'project_code' => 'OPS-UNIQUE', 'ref_no' => 'OPS-REF', 'agency' => 'Local Agency',
        'contract_amount' => '500.00', 'ABC' => '600.00', 'status' => 'Implementation',
    ]);
    $this->signInBiddingUser();
    $payload = $this->validBiddingPayload();
    $payload['project_id'] = 'OPS-UNIQUE';
    $payload['status'] = 'Draft';

    $this->post(route('project.bidding.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();

    $bidding = ProjectInformation::query()->sole();
    expect((int) $project->fresh()->project_information_id)->toBe((int) $bidding->getKey())
        ->and($project->fresh()->status)->toBe('Implementation')
        ->and($bidding->status)->toBe('Draft')
        ->and(Project::query()->count())->toBe(1);
    $this->assertDatabaseHas('project_award_events', ['project_id' => $project->project_id,
        'project_information_id' => $bidding->getKey(), 'event_type' => 'source_link_auto']);
});

it('automatically links a uniquely identified bidding record during MMC project creation', function () {
    $company = Company::query()->firstOrCreate(['code' => 'MMC'], ['name' => 'Metro-Mobilia', 'is_active' => true]);
    $bidding = ProjectInformation::query()->create([
        'company_id' => $company->company_id, 'project_id' => 'OPS-NEW',
        'project_name' => 'Existing Bidding', 'procuring_entity' => 'Local Agency',
        'approved_budget_contract_abc' => '600.00', 'status' => 'Draft',
    ]);
    $this->signInBiddingUser();

    $this->post(route('projects.store'), [
        'ref_no' => 'NEW-REF', 'contract_number' => 'OPS-NEW', 'project_name' => 'New Project List record',
        'agency' => '__other__', 'other_agency' => 'Local Agency', 'contract_amount' => '500.00', 'ABC' => '600.00',
        'start_date' => '2026-11-01', 'end_date' => '2027-01-01', 'status' => 'Pending',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $project = Project::query()->sole();
    expect((int) $project->project_information_id)->toBe((int) $bidding->getKey())
        ->and($project->status)->toBe('Pending')
        ->and($bidding->fresh()->status)->toBe('Draft');
    $this->assertDatabaseHas('project_award_events', ['project_id' => $project->project_id,
        'project_information_id' => $bidding->getKey(), 'event_type' => 'source_link_auto']);
});

it('leaves ambiguous registration matches unlinked for Operations review', function () {
    $company = Company::query()->firstOrCreate(['code' => 'MMC'], ['name' => 'Metro-Mobilia', 'is_active' => true]);
    foreach (['A', 'B'] as $suffix) {
        Project::query()->create([
            'company_id' => $company->company_id, 'project_name' => 'Candidate '.$suffix,
            'project_code' => 'OPS-DUPLICATE', 'ref_no' => 'REF-'.$suffix, 'agency' => 'Local Agency',
            'contract_amount' => '500.00', 'ABC' => '600.00', 'status' => 'Implementation',
        ]);
    }
    $this->signInBiddingUser();
    $payload = $this->validBiddingPayload();
    $payload['project_id'] = 'OPS-DUPLICATE';

    $this->post(route('project.bidding.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();

    expect(Project::query()->whereNotNull('project_information_id')->count())->toBe(0)
        ->and(Project::query()->count())->toBe(2)
        ->and(ProjectInformation::query()->count())->toBe(1)
        ->and(DB::table('project_award_events')->where('event_type', 'source_link_auto')->count())->toBe(0);
    $this->get(route('operations.lifecycle.reconcile'))->assertOk()->assertSee('Needs review — multiple candidates');
});

it('never automatically links an MI owned project to an MMC bidding registration', function () {
    $mi = Company::query()->firstOrCreate(['code' => 'MI'], ['name' => 'MI', 'is_active' => true]);
    $project = Project::query()->create([
        'company_id' => $mi->company_id, 'project_name' => 'MI owned project',
        'project_code' => 'CROSS-COMPANY', 'ref_no' => 'MI-REF', 'agency' => 'Local Agency',
        'contract_amount' => '500.00', 'ABC' => '600.00', 'status' => 'Implementation',
    ]);
    $this->signInBiddingUser();
    $payload = $this->validBiddingPayload();
    $payload['project_id'] = 'CROSS-COMPANY';

    $this->post(route('project.bidding.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();

    expect($project->fresh()->project_information_id)->toBeNull()
        ->and(ProjectInformation::query()->sole()->company_id)->not->toBe($mi->company_id)
        ->and(DB::table('project_award_events')->where('event_type', 'source_link_auto')->count())->toBe(0);
});

it('denies historical source confirmation to Finance and to another company’s project', function () {
    $records = lifecycleRecords();
    $records['project']->update(['project_information_id' => null]);
    $records['project']->forceFill(['company_id' => Company::query()->firstOrCreate(['code' => 'MI'], ['name' => 'MI', 'is_active' => true])->company_id])->save();
    $this->signInBiddingUser();

    $this->get(route('operations.lifecycle.reconcile'))->assertOk()->assertDontSee('One exact candidate');
    $this->post(route('operations.lifecycle.reconcile.confirm'), [
        'bidding_id' => $records['bidding']->getKey(), 'project_id' => $records['project']->project_id,
    ])->assertNotFound();

    auth()->logout();
    $this->signInBiddingUser('finance');
    $this->get(route('operations.lifecycle.reconcile'))->assertForbidden();
    $this->post(route('operations.lifecycle.reconcile.confirm'), [
        'bidding_id' => $records['bidding']->getKey(), 'project_id' => $records['project']->project_id,
    ])->assertForbidden();
    expect($records['project']->fresh()->project_information_id)->toBeNull();
});

it('starts a lifecycle record from the verified existing project and lot records without changing operational statuses', function () {
    $records = lifecycleRecords();
    $this->signInBiddingUser();

    startLifecycleTracking($records)->assertRedirect(route('operations.lifecycle.show', ProjectLifecycleTrack::query()->first()))
        ->assertSessionHasNoErrors();

    $track = ProjectLifecycleTrack::query()->sole();
    expect($track->current_stage)->toBe('Implementation')
        ->and($track->project_id)->toBe($records['project']->project_id)
        ->and($track->project_information_id)->toBe($records['bidding']->getKey())
        ->and($track->legacy_lot_id)->toBe($records['legacyLot']->getKey())
        ->and($track->bidding_lot_id)->toBe($records['biddingLot']->getKey())
        ->and($track->owner_user_id)->toBe($records['owner']->user_id)
        ->and($records['project']->fresh()->status)->toBe('Implementation')
        ->and($records['bidding']->fresh()->status)->toBe('Awarded')
        ->and(Project::query()->count())->toBe(1);
    $this->assertDatabaseHas('project_lifecycle_events', [
        'project_lifecycle_track_id' => $track->getKey(), 'event_type' => 'tracking_started', 'to_stage' => 'Implementation',
    ]);

    startLifecycleTracking($records)->assertSessionHasErrors('project_id');
    expect(ProjectLifecycleTrack::query()->count())->toBe(1);
});

it('rejects unrelated project bidding and lot combinations without saving lifecycle records', function () {
    $records = lifecycleRecords('2', 'Lot 9');
    $this->signInBiddingUser();

    startLifecycleTracking($records)->assertSessionHasErrors('bidding_lot_id');
    expect(ProjectLifecycleTrack::query()->count())->toBe(0)
        ->and(Project::query()->count())->toBe(1)
        ->and($records['project']->fresh()->status)->toBe('Implementation');
});

it('tracks separate lots at separate lifecycle stages while sharing the same project masters', function () {
    $records = lifecycleRecords();
    $secondLegacyLot = Lot::query()->create([
        'project_id' => $records['project']->project_id, 'lot_name' => '9', 'contract_no' => 'LC-LOT-9',
    ]);
    $secondBiddingLot = ProjectLot::query()->create([
        'project_id' => $records['bidding']->getKey(), 'lot_no' => 'Lot 9',
    ]);
    $this->signInBiddingUser();

    startLifecycleTracking($records)->assertRedirect();
    startLifecycleTracking($records, [
        'legacy_lot_id' => $secondLegacyLot->getKey(), 'bidding_lot_id' => $secondBiddingLot->getKey(),
    ])->assertRedirect();
    $deliveryTrack = ProjectLifecycleTrack::query()->where('legacy_lot_id', $records['legacyLot']->getKey())->firstOrFail();
    $implementationTrack = ProjectLifecycleTrack::query()->where('legacy_lot_id', $secondLegacyLot->getKey())->firstOrFail();

    $this->patch(route('operations.lifecycle.update', $deliveryTrack), ['stage' => 'Delivery'])->assertRedirect();

    expect($deliveryTrack->fresh()->current_stage)->toBe('Delivery')
        ->and($implementationTrack->fresh()->current_stage)->toBe('Implementation')
        ->and(Project::query()->count())->toBe(1)
        ->and(ProjectInformation::query()->count())->toBe(1);
    $this->get(route('operations.lifecycle.index'))->assertOk()
        ->assertSee('Tracked lot stage: Delivery (separate)')
        ->assertSee('Implementation');
});

it('advances an eligible project only after an authorized user verifies an archived NOA', function () {
    $records = lifecycleRecords();
    $records['project']->update(['status' => 'Pending']);
    $records['bidding']->update(['notice_of_award_date' => '2026-10-15']);
    $this->signInBiddingUser();
    startLifecycleTracking($records)->assertRedirect();
    $track = ProjectLifecycleTrack::query()->sole();
    $document = lifecycleEvidenceDocument($records['bidding'], 'Official NOA');

    $this->post(route('operations.lifecycle.verify-noa', $track), [
        'reference' => 'NOA-2026-001', 'document_id' => $document->getKey(),
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($records['project']->fresh()->status)->toBe('Awarded')
        ->and($track->fresh()->current_stage)->toBe('Awarded');
    $event = $track->fresh()->events()->where('event_type', 'noa_verified')->sole();
    expect($event->metadata)->toMatchArray([
        'reference' => 'NOA-2026-001', 'document_id' => $document->getKey(),
        'event_date' => '2026-10-15', 'verified_by' => auth()->id(),
    ]);

    $this->post(route('operations.lifecycle.verify-noa', $track), [
        'reference' => 'NOA-2026-001', 'document_id' => $document->getKey(),
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($track->fresh()->events()->where('event_type', 'noa_verified')->count())->toBe(1);
    expect($track->fresh()->events()->where('event_type', 'noa_verified')->sole()->metadata)
        ->toMatchArray(['project_status_before' => 'Pending', 'project_status_after' => 'Awarded']);
});

it('does not advance a project when NOA evidence is missing or belongs to another bidding record', function () {
    $records = lifecycleRecords();
    $records['project']->update(['status' => 'Pending']);
    $records['bidding']->update(['notice_of_award_date' => '2026-10-15']);
    $otherBidding = ProjectInformation::query()->create([
        'project_id' => 'BID-'.fake()->unique()->numerify('####'), 'project_name' => 'Other bid',
        'procuring_entity' => 'Test Agency', 'approved_budget_contract_abc' => '900.00', 'status' => 'Awarded',
    ]);
    $this->signInBiddingUser();
    startLifecycleTracking($records)->assertRedirect();
    $track = ProjectLifecycleTrack::query()->sole();
    $foreignDocument = lifecycleEvidenceDocument($otherBidding, 'Unrelated document');

    $this->post(route('operations.lifecycle.verify-noa', $track), ['reference' => 'NOA-001'])
        ->assertSessionHasErrors(['document_id']);
    $this->post(route('operations.lifecycle.verify-noa', $track), [
        'reference' => 'NOA-001', 'document_id' => $foreignDocument->getKey(),
    ])->assertUnprocessable();

    expect($records['project']->fresh()->status)->toBe('Pending')
        ->and($track->fresh()->events()->where('event_type', 'noa_verified')->count())->toBe(0);
});

it('advances to implementation only after verified NOA and NTP evidence and creates no delivery receipt', function () {
    $records = lifecycleRecords();
    $records['project']->update(['status' => 'Pending']);
    $records['bidding']->update(['notice_of_award_date' => '2026-10-15']);
    $this->signInBiddingUser();
    startLifecycleTracking($records)->assertRedirect();
    $track = ProjectLifecycleTrack::query()->sole();
    $noa = lifecycleEvidenceDocument($records['bidding'], 'Official NOA');
    $ntp = lifecycleEvidenceDocument($records['bidding'], 'Official NTP');

    $this->post(route('operations.lifecycle.verify-ntp', $track), [
        'reference' => 'NTP-001', 'notice_date' => '2026-10-20', 'effectivity_date' => '2026-11-01', 'document_id' => $ntp->getKey(),
    ])->assertSessionHasErrors('reference');
    expect($records['project']->fresh()->status)->toBe('Pending');

    $this->post(route('operations.lifecycle.verify-noa', $track), [
        'reference' => 'NOA-001', 'document_id' => $noa->getKey(),
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('operations.lifecycle.verify-ntp', $track), [
        'reference' => 'NTP-001', 'notice_date' => '2026-10-20', 'effectivity_date' => '2026-11-01', 'document_id' => $ntp->getKey(),
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($records['project']->fresh()->status)->toBe('Implementation')
        ->and($track->fresh()->current_stage)->toBe('Implementation')
        ->and(DB::table('deliveries')->count())->toBe(0);
    $event = $track->fresh()->events()->where('event_type', 'ntp_verified')->sole();
    expect($event->metadata)->toMatchArray([
        'reference' => 'NTP-001', 'document_id' => $ntp->getKey(),
        'event_date' => '2026-10-20', 'effectivity_date' => '2026-11-01', 'verified_by' => auth()->id(),
    ]);
});

it('keeps a partial NOA award at lot level until every existing bidding lot has verified evidence', function () {
    $records = lifecycleRecords();
    $records['project']->update(['status' => 'Pending']);
    $records['bidding']->update(['notice_of_award_date' => '2026-10-15']);
    $secondBiddingLot = ProjectLot::query()->create(['project_id' => $records['bidding']->getKey(), 'lot_no' => 'Lot 9']);
    $secondLegacyLot = Lot::query()->create([
        'project_id' => $records['project']->project_id, 'lot_name' => '9', 'contract_no' => 'LC-LOT-9',
    ]);
    $this->signInBiddingUser();
    startLifecycleTracking($records)->assertRedirect();
    startLifecycleTracking($records, [
        'legacy_lot_id' => $secondLegacyLot->getKey(), 'bidding_lot_id' => $secondBiddingLot->getKey(),
    ])->assertRedirect();
    $tracks = ProjectLifecycleTrack::query()->orderBy('id')->get();
    $documents = [
        lifecycleEvidenceDocument($records['bidding'], 'Lot 2 NOA'),
        lifecycleEvidenceDocument($records['bidding'], 'Lot 9 NOA'),
    ];

    $this->post(route('operations.lifecycle.verify-noa', $tracks[0]), [
        'reference' => 'NOA-LOT-2', 'document_id' => $documents[0]->getKey(),
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($records['project']->fresh()->status)->toBe('Pending');

    $this->post(route('operations.lifecycle.verify-noa', $tracks[1]), [
        'reference' => 'NOA-LOT-9', 'document_id' => $documents[1]->getKey(),
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($records['project']->fresh()->status)->toBe('Awarded');
});

it('preserves an advanced Project List status when a late NOA is verified', function () {
    $records = lifecycleRecords();
    $records['project']->update(['status' => 'Delivered']);
    $records['bidding']->update(['notice_of_award_date' => '2026-10-15']);
    $this->signInBiddingUser();
    startLifecycleTracking($records)->assertRedirect();
    $track = ProjectLifecycleTrack::query()->sole();
    $document = lifecycleEvidenceDocument($records['bidding'], 'Late NOA');

    $this->post(route('operations.lifecycle.verify-noa', $track), [
        'reference' => 'NOA-LATE', 'document_id' => $document->getKey(),
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($records['project']->fresh()->status)->toBe('Delivered')
        ->and($track->fresh()->current_stage)->toBe('Delivery');
});

it('restricts official trigger verification to the authenticated MMC operations role', function () {
    $records = lifecycleRecords();
    $records['project']->update(['status' => 'Pending']);
    $records['bidding']->update(['notice_of_award_date' => '2026-10-15']);
    $operationsUser = $this->signInBiddingUser();
    startLifecycleTracking($records)->assertRedirect();
    $track = ProjectLifecycleTrack::query()->sole();
    $document = lifecycleEvidenceDocument($records['bidding'], 'Official NOA');
    auth()->logout();
    $this->signInBiddingUser('finance');

    $this->post(route('operations.lifecycle.verify-noa', $track), [
        'reference' => 'NOA-001', 'document_id' => $document->getKey(),
    ])->assertForbidden();

    expect($operationsUser->exists)->toBeTrue()
        ->and($records['project']->fresh()->status)->toBe('Pending');
});

it('maps an existing published bidding record to Submitted without advancing its stored status', function () {
    $company = Company::query()->firstOrCreate(['code' => 'MMC'], ['name' => 'Metro-Mobilia', 'is_active' => true]);
    $bidding = ProjectInformation::query()->create([
        'project_id' => 'BID-'.fake()->unique()->numerify('####'), 'project_name' => 'Published Opportunity',
        'procuring_entity' => 'Test Agency', 'approved_budget_contract_abc' => '900.00', 'status' => 'Published',
    ]);
    $this->signInBiddingUser();

    $this->post(route('operations.lifecycle.store'), ['bidding_id' => $bidding->getKey()])->assertRedirect()->assertSessionHasNoErrors();

    expect(ProjectLifecycleTrack::query()->sole()->current_stage)->toBe('Submitted')
        ->and(ProjectLifecycleTrack::query()->sole()->project_id)->toBeNull()
        ->and($bidding->fresh()->status)->toBe('Published')
        ->and($company->is_active)->toBeTrue();
});

it('enforces sequential lifecycle transitions and keeps the Project List status unchanged', function () {
    $records = lifecycleRecords();
    $this->signInBiddingUser();
    startLifecycleTracking($records)->assertRedirect();
    $track = ProjectLifecycleTrack::query()->sole();

    $this->patch(route('operations.lifecycle.update', $track), ['stage' => 'Billing', 'note' => 'Skip ahead'])
        ->assertSessionHasErrors('stage');
    expect($track->fresh()->current_stage)->toBe('Implementation')
        ->and($records['project']->fresh()->status)->toBe('Implementation');

    $this->patch(route('operations.lifecycle.update', $track), ['stage' => 'Delivery', 'note' => 'Delivery phase began'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($track->fresh()->current_stage)->toBe('Delivery')
        ->and($records['project']->fresh()->status)->toBe('Implementation');
    $this->assertDatabaseHas('project_lifecycle_events', [
        'project_lifecycle_track_id' => $track->getKey(), 'event_type' => 'stage_changed', 'from_stage' => 'Implementation', 'to_stage' => 'Delivery',
    ]);
});

it('audits alternative outcomes and refuses to advance a closed lost or disqualified record', function (string $outcome) {
    $records = lifecycleRecords();
    $this->signInBiddingUser();
    startLifecycleTracking($records)->assertRedirect();
    $track = ProjectLifecycleTrack::query()->sole();

    $this->patch(route('operations.lifecycle.update', $track), ['outcome' => $outcome, 'note' => 'Recorded result'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->patch(route('operations.lifecycle.update', $track), ['stage' => 'Delivery'])
        ->assertSessionHasErrors('stage');

    expect($track->fresh()->outcome)->toBe($outcome)
        ->and($records['project']->fresh()->status)->toBe('Implementation');
    $this->assertDatabaseHas('project_lifecycle_events', [
        'project_lifecycle_track_id' => $track->getKey(), 'event_type' => 'outcome_changed', 'outcome' => $outcome,
    ]);
})->with(['Lost', 'Disqualified', 'Cancelled']);

it('records milestones and required document tasks and filters overdue work', function () {
    $records = lifecycleRecords();
    $this->travelTo(now()->startOfDay()->addHours(12));
    $this->signInBiddingUser();
    startLifecycleTracking($records, ['next_action_due_at' => now()->subDay()->format('Y-m-d H:i:s')])->assertRedirect();
    $track = ProjectLifecycleTrack::query()->sole();

    $this->post(route('operations.lifecycle.tasks.store', $track), [
        'kind' => 'required_document', 'title' => 'Notice to proceed', 'due_at' => now()->subDay()->format('Y-m-d'),
        'owner_user_id' => $records['owner']->user_id,
    ])->assertRedirect()->assertSessionHasNoErrors();
    $task = $track->tasks()->sole();
    $this->patch(route('operations.lifecycle.tasks.update', [$track, $task]), ['status' => 'complete'])
        ->assertRedirect()->assertSessionHasNoErrors();

    $this->get(route('operations.lifecycle.index', ['overdue' => '1']))
        ->assertOk()->assertSee('SME Lifecycle Package')->assertSee('Overdue');
    $this->get(route('operations.lifecycle.show', $track))
        ->assertOk()->assertSee('Notice to proceed')->assertSee('Data-backed risk signals')
        ->assertSee('Project List operational status')->assertSee('₱600.00');
    expect($task->fresh()->status)->toBe('complete');
    $this->assertDatabaseHas('project_lifecycle_events', ['event_type' => 'task_created']);
    $this->assertDatabaseHas('project_lifecycle_events', ['event_type' => 'task_status_changed']);
});

it('limits lifecycle records and assignments to the active MMC company', function () {
    $records = lifecycleRecords();
    $this->signInBiddingUser();
    startLifecycleTracking($records)->assertRedirect();
    $track = ProjectLifecycleTrack::query()->sole();
    $otherCompany = Company::query()->create(['name' => 'MI', 'code' => 'MI', 'is_active' => true]);
    $otherUser = User::factory()->create(['role' => 'user', 'username' => fake()->unique()->userName()]);
    $otherUser->assignRole(Role::findOrCreate('user', 'web'));
    $otherUser->companies()->attach($otherCompany);

    $this->patch(route('operations.lifecycle.update', $track), [
        'owner_user_id' => $otherUser->user_id, 'next_action' => 'Untrusted assignment',
    ])->assertSessionHasErrors('owner_user_id');
    ProjectLifecycleTrack::query()->whereKey($track->getKey())->update(['company_id' => $otherCompany->company_id]);
    $this->get(route('operations.lifecycle.show', $track))->assertNotFound();
    $this->withSession(['company_id' => $otherCompany->company_id])->get(route('operations.lifecycle.index'))->assertForbidden();
});

it('shows MMC PPL financial data only through a verified project and lot source link', function () {
    $records = lifecycleRecords();
    $company = $records['company'];
    $ppl = PplForm::query()->create([
        'company_id' => $company->company_id, 'project_code' => 'SME-2026', 'lot_number' => 'Lot 2',
        'project_title' => 'SME Lifecycle Package', 'project_id_no' => 'LC-LOT-2', 'abc' => '157751301.52',
    ]);
    MmcPplSourceLink::query()->create([
        'company_id' => $company->company_id, 'ppl_form_id' => $ppl->getKey(),
        'project_information_id' => $records['bidding']->getKey(), 'project_id' => $records['project']->project_id,
        'legacy_lot_id' => $records['legacyLot']->getKey(), 'bidding_lot_id' => $records['biddingLot']->getKey(),
        'match_status' => 'verified', 'match_origin' => 'manual', 'confirmed_by' => $records['owner']->user_id, 'confirmed_at' => now(),
    ]);
    $this->signInBiddingUser();
    startLifecycleTracking($records)->assertRedirect();
    $track = ProjectLifecycleTrack::query()->sole();

    $this->get(route('operations.lifecycle.show', $track))
        ->assertOk()->assertSee('Verified MMC PPL source link')->assertSee('PPL Form #'.$ppl->getKey())
        ->assertDontSee('157751301.52')
        ->assertSee('₱600.00')->assertSee('Bidding ABC');
});
