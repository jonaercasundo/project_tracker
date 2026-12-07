<?php

use App\Models\Company;
use App\Models\MmcPplSourceLink;
use App\Models\PplFactoryCostLine;
use App\Models\PplForm;
use App\Models\Project;
use App\Models\ProjectInformation;
use App\Models\ProjectLifecycleTrack;
use App\Models\User;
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

it('offers add or view Factory Cost actions for verified PPL forms on the project list', function () {
    $user = $this->signInBiddingUser('finance');
    $company = $user->currentCompany();
    $track = financeLifecycleTrack($company, $user);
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

    $editUrl = route('ppl_forms.edit', ['id' => $form->getKey()]).'#factory-cost-heading';
    $this->get(route('finance.operations.lifecycle.index'))
        ->assertOk()
        ->assertSee('Add Factory Cost')
        ->assertSee($editUrl, false);

    PplFactoryCostLine::query()->create([
        'company_id' => $company->company_id,
        'ppl_form_id' => $form->getKey(),
        'project_code' => $form->project_code,
        'project_title' => $form->project_title,
        'lot_number' => $form->lot_number,
        'region' => $form->region,
        'item_code' => 'FC-SKU-1',
        'description' => 'Factory cost item',
        'unit' => 'pcs',
        'supplier_name' => 'Factory Cost Supplier',
        'currency' => 'PHP',
        'exchange_rate_php' => '1.000000',
        'cost_type' => 'actual',
        'source_reference' => 'FC-INVOICE-1',
        'source_allocation_key' => 'FC-INVOICE-1-LOT-1',
    ]);

    $this->get(route('finance.operations.lifecycle.index'))
        ->assertOk()
        ->assertSee('View Factory Cost')
        ->assertSee(route('ppl_forms.show', ['id' => $form->getKey()]).'#factory-cost-heading', false);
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
