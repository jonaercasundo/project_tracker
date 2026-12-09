<?php

use App\Models\BiddingKeyStage;
use App\Models\Company;
use App\Models\MmcPplSourceLink;
use App\Models\New\Item as CatalogItem;
use App\Models\PplFactoryCostLine;
use App\Models\PplForm;
use App\Models\Project;
use App\Models\ProjectInformation;
use App\Models\ProjectItem;
use App\Models\ProjectLifecycleTrack;
use App\Models\ProjectLot;
use App\Models\User;
use App\Services\PplFactoryCostService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\FinancialPlanTestCase;

pest()->extend(FinancialPlanTestCase::class)->in(__FILE__);

function financeLifecycleTrack(Company $company, User $user): ProjectLifecycleTrack
{
    $identifier = fake()->unique()->numerify('####');
    $project = Project::query()->create([
        'project_name' => 'Lifecycle Finance View '.$identifier,
        'project_code' => 'FIN-LC-'.$identifier,
        'ref_no' => 'FIN-LC-REF-'.$identifier,
        'agency' => 'Finance Test Agency',
        'contract_amount' => '250.00',
        'ABC' => '300.00',
        'status' => 'Implementation',
    ]);

    $bidding = ProjectInformation::query()->create([
        'project_id' => 'FIN-LC-'.$identifier,
        'project_code' => 'FIN-LC-'.$identifier,
        'project_name' => 'Lifecycle Finance View '.$identifier,
        'procuring_entity' => 'Finance Test Agency',
        'approved_budget_contract_abc' => '350.00',
        'status' => 'Awarded',
    ]);

    return ProjectLifecycleTrack::query()->create([
        'company_id' => $company->company_id,
        'project_id' => $project->project_id,
        'project_information_id' => $bidding->getKey(),
        'scope_key' => 'project:'.$project->project_id,
        'current_stage' => 'Implementation',
        'next_action' => 'Confirm delivery schedule',
        'created_by' => $user->user_id,
    ]);
}

it('shows the existing lifecycle dashboard in the MMC Finance sidebar as a read-only view', function () {
    $user = $this->signInBiddingUser('finance');
    $company = $user->currentCompany();
    $track = financeLifecycleTrack($company, $user);

    $this->get(route('finance.operations.lifecycle.index'))
        ->assertOk()
        ->assertSee('Project & Bidding List')
        ->assertDontSee('Factory Costs')
        ->assertSee(route('finance.operations.lifecycle.index'))
        ->assertSee('Lifecycle Finance View')
        ->assertSee('href="'.route('bidding.show', $track->bidding).'" class="font-semibold text-blue-700 hover:underline">View</a>', false)
        ->assertSee('Finance view is read only')
        ->assertDontSee('Start tracking existing records');

    $this->get(route('finance.operations.lifecycle.show', $track))
        ->assertOk()
        ->assertSee('Stage history')
        ->assertSee('Project List operational status')
        ->assertSee('Finance view is read only')
        ->assertDontSee('Save lifecycle change')
        ->assertDontSee('Save action &amp; owner')
        ->assertDontSee('Add task');

    $this->get(route('bidding.show', $track->bidding))
        ->assertOk()
        ->assertDontSee('Edit bidding')
        ->assertDontSee('Record award reversal')
        ->assertDontSee('Document control')
        ->assertDontSee('Documents');
});

it('shows an icon-only Factory Cost input button that opens the selected PPL cost section', function () {
    $user = $this->signInBiddingUser('finance');
    $company = $user->currentCompany();
    $track = financeLifecycleTrack($company, $user);
    $track->project->forceFill(['project_information_id' => $track->project_information_id])->save();
    $form = PplForm::query()->create([
        'company_id' => $company->company_id,
        'project_code' => 'FC-LINKED-1',
        'lot_number' => 'Lot 1',
        'project_title' => 'Linked Factory Cost Project',
        'region' => 'NCR',
    ]);
    MmcPplSourceLink::query()->create([
        'company_id' => $company->company_id,
        'ppl_form_id' => $form->getKey(),
        'project_id' => $track->project_id,
        'project_information_id' => $track->project_information_id,
        'match_status' => 'verified',
        'match_origin' => 'manual',
        'confirmed_by' => $user->user_id,
        'confirmed_at' => now(),
    ]);

    $this->get(route('finance.operations.lifecycle.index'))
        ->assertOk()
        ->assertSee('aria-label="Input Factory Cost"', false)
        ->assertSee('title="Input Factory Cost"', false)
        ->assertSee(str_replace('&', '&amp;', route('finance.ppl.factory_cost_entry', [
            'project_id' => $track->project_id,
            'project_information_id' => $track->project_information_id,
            'track_id' => $track->getKey(),
        ])), false)
        ->assertDontSee('>Input Factory Cost<', false);

    $this->get(route('finance.ppl.factory_cost_entry', [
        'project_id' => $track->project_id,
        'project_information_id' => $track->project_information_id,
        'track_id' => $track->getKey(),
    ]))->assertOk()->assertSee('Input Factory Cost');
});

it('opens direct cost entry and saves allocated project items by key stage', function () {
    $user = $this->signInBiddingUser('finance');
    $company = $user->currentCompany();
    $track = financeLifecycleTrack($company, $user);
    $track->project->forceFill(['project_information_id' => $track->project_information_id])->save();
    $project = $track->project;
    $track->forceFill(['project_id' => null])->save();
    $source = [
        'project_id' => $project->getKey(),
        'project_information_id' => $track->project_information_id,
        'track_id' => $track->getKey(),
    ];
    $catalogItem = CatalogItem::query()->create([
        'code_prefix' => 'FC',
        'item_name' => 'Direct entry test item',
        'description' => 'Direct entry description',
        'unit' => 'pcs',
        'price' => '999.00',
        'supplier_price' => '888.00',
        'active' => true,
    ]);
    $lot = ProjectLot::query()->create([
        'project_id' => $track->project_information_id,
        'lot_no' => 'Lot 1',
        'region' => 'NCR',
    ]);
    $keyStage = BiddingKeyStage::query()->create([
        'project_id' => $track->project_information_id,
        'lot_id' => $lot->getKey(),
        'name' => 'Key Stage 1',
    ]);
    $projectItem = ProjectItem::query()->create([
        'lot_id' => $lot->getKey(),
        'item_no' => 1,
        'item_description' => 'Allocated item description',
        'unit' => 'pcs',
        'quantity' => '5.00',
        'keystage_id' => $keyStage->getKey(),
        'catalog_item_id' => $catalogItem->getKey(),
    ]);
    ProjectItem::query()->create([
        'lot_id' => $lot->getKey(),
        'item_no' => 2,
        'item_description' => 'Second allocated item',
        'unit' => 'box',
        'quantity' => '2.00',
        'keystage_id' => $keyStage->getKey(),
    ]);
    $differentTrack = financeLifecycleTrack($company, $user);
    $otherLot = ProjectLot::query()->create([
        'project_id' => $differentTrack->project_information_id,
        'lot_no' => 'Lot 2',
    ]);
    ProjectItem::query()->create([
        'lot_id' => $otherLot->getKey(),
        'item_no' => 1,
        'item_description' => 'Other project allocated item',
        'unit' => 'set',
        'quantity' => '1.00',
    ]);

    $this->get(route('finance.ppl.factory_cost_entry', $source))
        ->assertOk()
        ->assertSee('Input Factory Cost')
        ->assertSee($project->project_name)
        ->assertSee('Key Stage 1')
        ->assertSee('Allocated item description')
        ->assertSee('Second allocated item')
        ->assertDontSee($catalogItem->item_name)
        ->assertDontSee('Other project allocated item')
        ->assertDontSee('Search SKU or item name')
        ->assertSee('Qty allocated');

    $this->get(route('finance.ppl.factory_cost_entry', array_replace($source, ['track_id' => $differentTrack->getKey()])))
        ->assertNotFound();

    $this->post(route('finance.ppl.factory_cost_entry.store'), $source + [
        'project_item_id' => $projectItem->getKey(),
        'supplier_name' => 'Direct Entry Supplier',
        'quantity' => '5.000',
        'unit_cost' => '2.0000',
        'currency' => 'PHP',
        'cost_type' => 'actual',
        'source_reference' => 'DIRECT-INV-1',
        'source_allocation_key' => 'DIRECT-INV-1-PROJECT',
    ])->assertRedirect(route('finance.ppl.factory_cost_entry', [
        'project_id' => $project->getKey(),
        'project_information_id' => $track->project_information_id,
        'bidding_lot_id' => $lot->getKey(),
        'track_id' => $track->getKey(),
    ]));

    $form = PplForm::query()->where('company_id', $company->company_id)->where('project_code', $project->project_code)->firstOrFail();
    $this->assertDatabaseHas('ppl_factory_cost_lines', [
        'company_id' => $company->company_id,
        'ppl_form_id' => $form->getKey(),
        'project_item_id' => $projectItem->getKey(),
        'keystage_id' => $keyStage->getKey(),
        'item_code' => $catalogItem->item_id,
        'source_reference' => 'DIRECT-INV-1',
    ]);
    $this->assertDatabaseHas('mmc_ppl_source_links', [
        'company_id' => $company->company_id,
        'ppl_form_id' => $form->getKey(),
        'match_status' => 'verified',
    ]);
});

it('shows implementation allocations from the matching lot when bidding items are empty', function () {
    $user = $this->signInBiddingUser('finance');
    $track = financeLifecycleTrack($user->currentCompany(), $user);
    $track->project->forceFill(['project_information_id' => $track->project_information_id])->save();
    $biddingLot = ProjectLot::query()->create(['project_id' => $track->project_information_id, 'lot_no' => 'Lot 11']);
    Schema::create('keystage', function (Blueprint $table): void {
        $table->increments('keystage_id');
        $table->integer('lot_id');
        $table->integer('keystage_num');
        $table->string('description');
    });
    Schema::create('item', function (Blueprint $table): void {
        $table->increments('item_id');
        $table->string('item_name');
        $table->string('unit')->nullable();
        $table->decimal('supplier_price', 15, 2)->nullable();
    });
    Schema::create('package_content', function (Blueprint $table): void {
        $table->integer('package_id');
        $table->integer('item_id');
        $table->integer('qty');
    });

    $selectedAllocation = null;
    foreach (['11' => 'Selected allocation', '12' => 'Different lot allocation'] as $number => $itemName) {
        $lotId = DB::table('lot')->insertGetId(['project_id' => $track->project_id, 'lot_name' => $number, 'contract_no' => 'Contract '.$number]);
        $stageId = DB::table('keystage')->insertGetId(['lot_id' => $lotId, 'keystage_num' => 2, 'description' => 'Stage for lot '.$number]);
        $packageId = DB::table('package')->insertGetId(['keystage_id' => $stageId, 'package_num' => 1]);
        $itemId = DB::table('item')->insertGetId([
            'item_name' => $itemName,
            'unit' => 'set',
            'supplier_price' => $number === 11 ? '1250.50' : '9999.00',
        ]);
        DB::table('package_content')->insert(['package_id' => $packageId, 'item_id' => $itemId, 'qty' => 5]);
        if ($number === 11) {
            $selectedAllocation = ['package_id' => $packageId, 'item_id' => $itemId, 'stage_id' => $stageId];
        }
    }
    $secondPackageId = DB::table('package')->insertGetId(['keystage_id' => $selectedAllocation['stage_id'], 'package_num' => 2]);
    $secondItemId = DB::table('item')->insertGetId(['item_name' => 'Second selected allocation', 'unit' => 'piece', 'supplier_price' => '600.00']);
    DB::table('package_content')->insert(['package_id' => $secondPackageId, 'item_id' => $secondItemId, 'qty' => 2]);

    $this->get(route('finance.ppl.factory_cost_entry', [
        'project_id' => $track->project_id,
        'project_information_id' => $track->project_information_id,
        'track_id' => $track->getKey(),
        'bidding_lot_id' => $biddingLot->getKey(),
    ]))->assertOk()
        ->assertSee('Stage for lot 11')
        ->assertSee('Selected allocation')
        ->assertSee('Qty per package')
        ->assertSee('Supplier price')
        ->assertSee('Factory / supplier')
        ->assertSee('Tax and additional purchase costs')
        ->assertSee('Forex exchange (USD → PHP)')
        ->assertSee('Allocated quantity: 5 set')
        ->assertSee('Second selected allocation')
        ->assertDontSee('name="costs[implementation:'.$selectedAllocation['package_id'].':'.$selectedAllocation['item_id'].'][quantity]"', false)
        ->assertSee('name="selected_allocations[]"', false)
        ->assertSee('name="costs[implementation:'.$selectedAllocation['package_id'].':'.$selectedAllocation['item_id'].'][unit_cost]"', false)
        ->assertSee('data-cost-card="implementation:'.$selectedAllocation['package_id'].':'.$selectedAllocation['item_id'].'"', false)
        ->assertDontSee('Stage for lot 12')
        ->assertDontSee('Different lot allocation');

    $allocationToken = 'implementation:'.$selectedAllocation['package_id'].':'.$selectedAllocation['item_id'];
    $secondAllocationToken = 'implementation:'.$secondPackageId.':'.$secondItemId;
    $this->post(route('finance.ppl.factory_cost_entry.batch'), [
        'project_id' => $track->project_id,
        'project_information_id' => $track->project_information_id,
        'track_id' => $track->getKey(),
        'bidding_lot_id' => $biddingLot->getKey(),
        'selected_allocations' => [$allocationToken],
        'supplier_name' => 'Missing Forex Supplier',
        'purchase_origin' => 'international',
        'costs' => [$allocationToken => ['unit_cost' => '125.5000']],
    ])->assertSessionHasErrors('exchange_rate_php');
    $this->assertDatabaseMissing('ppl_factory_cost_lines', ['supplier_name' => 'Missing Forex Supplier']);

    $this->post(route('finance.ppl.factory_cost_entry.batch'), [
        'project_id' => $track->project_id,
        'project_information_id' => $track->project_information_id,
        'track_id' => $track->getKey(),
        'bidding_lot_id' => $biddingLot->getKey(),
        'selected_allocations' => [$allocationToken, $secondAllocationToken],
        'supplier_name' => 'Per Item Factory',
        'costs' => [
            $allocationToken => ['unit_cost' => '125.5000', 'tax_amount' => '8.5000', 'withholding_amount' => '3.0000', 'shipping_amount' => '2.0000', 'brokerage_amount' => '1.0000', 'other_cost_label' => 'Insurance', 'other_cost_amount' => '4.0000'],
            $secondAllocationToken => ['unit_cost' => '80.2500', 'source_allocation_key' => ''],
        ],
        'purchase_origin' => 'local',
    ])->assertRedirect(route('finance.ppl.factory_cost_entry', [
        'project_id' => $track->project_id,
        'project_information_id' => $track->project_information_id,
        'bidding_lot_id' => $biddingLot->getKey(),
        'track_id' => $track->getKey(),
    ]));

    $this->assertDatabaseHas('ppl_factory_cost_lines', [
        'item_code' => (string) $selectedAllocation['item_id'],
        'description' => 'Selected allocation',
        'implementation_item_id' => $selectedAllocation['item_id'],
        'implementation_package_id' => $selectedAllocation['package_id'],
        'implementation_keystage_id' => $selectedAllocation['stage_id'],
        'supplier_name' => 'Per Item Factory',
        'quantity' => '5.000',
        'unit_cost' => '125.5000',
        'tax_amount' => '8.5000',
        'withholding_amount' => '3.0000',
        'shipping_amount' => '2.0000',
        'brokerage_amount' => '1.0000',
        'other_cost_label' => 'Insurance',
        'other_cost_amount' => '4.0000',
        'purchase_origin' => 'local',
        'currency' => 'PHP',
        'cost_type' => 'actual',
    ]);
    $this->assertDatabaseHas('ppl_factory_cost_lines', [
        'item_code' => (string) $secondItemId,
        'description' => 'Second selected allocation',
        'implementation_item_id' => $secondItemId,
        'implementation_package_id' => $secondPackageId,
        'supplier_name' => 'Per Item Factory',
        'quantity' => '2.000',
        'unit_cost' => '80.2500',
        'cost_type' => 'actual',
    ]);

    $this->post(route('finance.ppl.factory_cost_entry.batch'), [
        'project_id' => $track->project_id,
        'project_information_id' => $track->project_information_id,
        'track_id' => $track->getKey(),
        'bidding_lot_id' => $biddingLot->getKey(),
        'selected_allocations' => [$secondAllocationToken],
        'supplier_name' => 'International Factory',
        'purchase_origin' => 'international',
        'exchange_rate_php' => '56.250000',
        'costs' => [
            $secondAllocationToken => ['unit_cost' => '10.0000', 'tax_amount' => '2.0000', 'withholding_amount' => '0.5000', 'shipping_amount' => '1.0000'],
        ],
    ])->assertRedirect(route('finance.ppl.factory_cost_entry', [
        'project_id' => $track->project_id,
        'project_information_id' => $track->project_information_id,
        'bidding_lot_id' => $biddingLot->getKey(),
        'track_id' => $track->getKey(),
    ]));

    $internationalLine = PplFactoryCostLine::query()->where('supplier_name', 'International Factory')->firstOrFail();
    expect($internationalLine->currency)->toBe('USD')
        ->and($internationalLine->exchange_rate_php)->toBe('56.250000')
        ->and(app(PplFactoryCostService::class)->amountInPhp($internationalLine))->toBe('1293.75');
});

it('rejects direct Factory Cost entry when the user lacks Finance permission or the project belongs to another company', function () {
    $user = $this->signInBiddingUser('user');
    $company = $user->currentCompany();
    $track = financeLifecycleTrack($company, $user);
    $source = [
        'project_id' => $track->project_id,
        'project_information_id' => $track->project_information_id,
        'track_id' => $track->getKey(),
    ];

    $this->get(route('finance.ppl.factory_cost_entry', $source))->assertForbidden();

    $finance = $this->signInBiddingUser('finance');
    $otherCompany = Company::query()->create(['code' => 'FC-OTHER', 'name' => 'Factory Cost Other', 'is_active' => true]);
    $otherTrack = financeLifecycleTrack($otherCompany, $finance);
    $this->get(route('finance.ppl.factory_cost_entry', [
        'project_id' => $otherTrack->project_id,
        'project_information_id' => $otherTrack->project_information_id,
        'track_id' => $otherTrack->getKey(),
    ]))->assertNotFound();
});

it('opens project-only finance list entries in a read-only project view', function () {
    $this->signInBiddingUser('finance');
    $project = Project::query()->create([
        'project_name' => 'Finance Read Only Project '.fake()->unique()->numerify('####'),
        'project_code' => 'FIN-READ-'.fake()->unique()->numerify('####'),
        'ref_no' => 'FIN-READ-REF-'.fake()->unique()->numerify('####'),
        'agency' => 'Finance Test Agency',
        'contract_amount' => '250.00',
        'ABC' => '300.00',
        'status' => 'Implementation',
    ]);

    $this->get(route('finance.operations.lifecycle.index'))
        ->assertSee(route('finance.projects.show', $project), false);

    $this->get(route('finance.projects.show', $project))
        ->assertOk()
        ->assertSee('Bidding document')
        ->assertSee('PhilGEPS Reference Number')
        ->assertSee('Project Number / Project ID')
        ->assertSee($project->project_name)
        ->assertDontSee('Edit project')
        ->assertDontSee('Save changes');

    if (Schema::hasColumn('projects', 'company_id')) {
        $otherCompany = Company::query()->create(['code' => 'MI', 'name' => 'MI', 'is_active' => true]);
        $otherProject = Project::query()->create([
            'company_id' => $otherCompany->company_id,
            'project_name' => 'Other Company Project',
            'project_code' => 'FIN-OTHER-'.fake()->unique()->numerify('####'),
            'ref_no' => 'FIN-OTHER-REF-'.fake()->unique()->numerify('####'),
            'agency' => 'Other Company',
            'contract_amount' => '0.00',
            'ABC' => '0.00',
            'status' => 'Pending',
        ]);

        $this->get(route('finance.projects.show', $otherProject))->assertNotFound();
    }
});

it('keeps finance users from writing lifecycle changes and hides another company records', function () {
    $user = $this->signInBiddingUser('finance');
    $company = $user->currentCompany();
    $track = financeLifecycleTrack($company, $user);

    $this->patch(route('operations.lifecycle.update', $track), ['stage' => 'Delivery'])->assertForbidden();

    $otherCompany = Company::query()->create(['code' => 'MI', 'name' => 'MI', 'is_active' => true]);
    $otherTrack = financeLifecycleTrack($otherCompany, $user);
    $this->get(route('finance.operations.lifecycle.show', $otherTrack))->assertNotFound();
});

it('does not expose the finance dashboard route to a user outside MMC context', function () {
    $miCompany = Company::query()->firstOrCreate(['code' => 'MI'], ['name' => 'MI', 'is_active' => true]);
    $user = User::factory()->create(['username' => fake()->unique()->userName(), 'role' => 'finance']);
    $user->assignRole(Role::findOrCreate('finance', 'web'));
    $user->companies()->attach($miCompany);
    $this->actingAs($user)->withSession(['company_id' => $miCompany->company_id]);

    $this->get(route('finance.operations.lifecycle.index'))->assertForbidden();
    $this->get(route('finance.dashboard'))->assertOk()->assertDontSee('Bidding & Project Monitoring');
});
