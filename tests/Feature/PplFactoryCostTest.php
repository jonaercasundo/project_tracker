<?php

use App\Models\Company;
use App\Models\New\Item as CatalogItem;
use App\Models\PplFactoryCostLine;
use App\Models\PplForm;
use App\Models\User;
use App\Services\PplFactoryCostService;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\FinancialPlanTestCase;

pest()->extend(FinancialPlanTestCase::class)->in(__FILE__);

/** @return array{form: PplForm, item: CatalogItem, user: User} */
function makePplFactoryCostFixture(User $user): array
{
    $company = $user->currentCompany();
    $identifier = fake()->unique()->numerify('######');
    $form = PplForm::query()->create([
        'company_id' => $company->company_id,
        'project_code' => 'FC-'.$identifier,
        'lot_number' => 'Lot 1',
        'project_title' => 'Factory Cost test project',
        'region' => 'NCR',
        'abc' => '100000.00',
    ]);
    $item = CatalogItem::query()->create([
        'code_prefix' => 'FC',
        'item_name' => 'Factory cost test item',
        'description' => 'Factory cost test description',
        'unit' => 'pcs',
        'price' => '9999.00',
        'supplier_price' => '8888.00',
        'active' => true,
    ]);

    return compact('form', 'item', 'user');
}

function factoryCostLinePayload(CatalogItem $item, array $overrides = []): array
{
    return array_replace([
        'catalog_item_id' => $item->getKey(),
        'supplier_name' => 'Factory Cost Supplier',
        'quantity' => '11881.000',
        'unit_cost' => '2.9900',
        'currency' => 'USD',
        'exchange_rate_php' => '63.000000',
        'cost_type' => 'actual',
        'source_reference' => 'INV-FC-001',
        'source_allocation_key' => 'INV-FC-001-LOT-1',
    ], $overrides);
}

it('renders Factory Cost on the actual PPL create, edit, and view screens', function () {
    $user = $this->signInBiddingUser('finance', 'MMC');
    $fixture = makePplFactoryCostFixture($user);

    $this->get(route('ppl_forms.factory_cost.inventory', ['id' => $fixture['form']->getKey(), 'q' => 'FC-']))
        ->assertOk()->assertJsonFragment([
            'sku' => $fixture['item']->item_id,
            'description' => 'Factory cost test description',
            'unit' => 'pcs',
        ]);
    $this->get(route('ppl_forms.create'))->assertOk()->assertSee('Factory Cost')->assertSee('Save this PPL Form first');
    $this->get(route('ppl_forms.edit', $fixture['form']))->assertOk()->assertSee('Factory Cost')->assertSee('Add from Inventory');
    $this->get(route('ppl_forms.show', $fixture['form']))->assertOk()->assertSee('Factory Cost')->assertSee('Not recorded');
});

it('lists company projects and lots with add or view Factory Cost actions', function () {
    $user = $this->signInBiddingUser('finance', 'MMC');
    $fixture = makePplFactoryCostFixture($user);
    $this->post(route('ppl_forms.factory_cost.lines.store', $fixture['form']), factoryCostLinePayload($fixture['item']))->assertRedirect();

    $emptyForm = PplForm::query()->create([
        'company_id' => $user->currentCompany()->company_id, 'project_code' => 'FC-EMPTY', 'lot_number' => 'Lot 2',
        'project_title' => 'Project without factory costs', 'region' => 'Visayas', 'abc' => '100.00',
    ]);

    $otherCompany = Company::query()->create(['name' => 'Factory Cost other tenant', 'code' => 'FC-OTHER', 'is_active' => true]);
    $otherForm = PplForm::query()->create([
        'company_id' => $otherCompany->company_id, 'project_code' => 'FC-PRIVATE', 'lot_number' => 'Lot 9',
        'project_title' => 'Private factory cost project', 'abc' => '100.00',
    ]);
    PplFactoryCostLine::query()->create([
        'company_id' => $otherCompany->company_id, 'ppl_form_id' => $otherForm->getKey(),
        'item_code' => 'PRIVATE-SKU', 'description' => 'Private item', 'unit' => 'pcs',
        'supplier_name' => 'Private Supplier', 'currency' => 'PHP', 'exchange_rate_php' => '1.000000',
        'cost_type' => 'actual', 'source_reference' => 'PRIVATE-INVOICE', 'source_allocation_key' => 'PRIVATE-ALLOC',
    ]);

    $this->get(route('finance.ppl.factory_costs.index'))
        ->assertOk()->assertSee('Factory Costs')->assertSee('Projects &amp; Lots', false)
        ->assertSee('Factory Cost test project')->assertSee('FC-EMPTY')->assertSee('Lot 2')
        ->assertSee('Add Factory Cost')->assertSee('View Factory Cost')
        ->assertSee(route('ppl_forms.edit', ['id' => $emptyForm->getKey()]).'#factory-cost-heading', false)
        ->assertSee(route('ppl_forms.show', ['id' => $fixture['form']->getKey()]).'#factory-cost-heading', false)
        ->assertDontSee('PRIVATE-INVOICE')->assertDontSee('FC-PRIVATE')->assertDontSee('Private factory cost project');
});

it('keeps quote and invoice totals separate and supports repeat purchases at different costs', function () {
    $user = $this->signInBiddingUser('finance', 'MMC');
    $fixture = makePplFactoryCostFixture($user);
    $url = route('ppl_forms.factory_cost.lines.store', $fixture['form']);

    $this->post($url, factoryCostLinePayload($fixture['item'], ['cost_type' => 'quote', 'quantity' => '2.000', 'unit_cost' => '3.0000', 'exchange_rate_php' => '60.000000', 'source_reference' => 'QUOTE-1', 'source_allocation_key' => 'QUOTE-1-LOT-1']))->assertRedirect();
    $this->post($url, factoryCostLinePayload($fixture['item']))->assertRedirect();
    $this->post($url, factoryCostLinePayload($fixture['item'], ['unit_cost' => '5.0000', 'quantity' => '2.000', 'source_reference' => 'INV-FC-002', 'source_allocation_key' => 'INV-FC-002-LOT-1']))->assertRedirect();

    $this->assertSame('2238023.97', app(PplFactoryCostService::class)->amountInPhp(PplFactoryCostLine::query()->where('source_reference', 'INV-FC-001')->firstOrFail()));
    $this->assertSame(3, PplFactoryCostLine::query()->where('catalog_item_id', $fixture['item']->getKey())->count());
    $this->assertDatabaseHas('ppl_factory_cost_lines', [
        'ppl_form_id' => $fixture['form']->getKey(), 'project_code' => $fixture['form']->project_code,
        'lot_number' => $fixture['form']->lot_number, 'region' => $fixture['form']->region,
        'description' => 'Factory cost test description',
    ]);
    $this->get(route('ppl_forms.show', $fixture['form']))
        ->assertOk()->assertSee('₱360.00')->assertSee('₱2,238,653.97')->assertSeeText('Factory cost test description');
});

it('shows incomplete for missing quantity, unit cost, or exchange rate instead of zero', function () {
    $user = $this->signInBiddingUser('finance', 'MMC');
    $fixture = makePplFactoryCostFixture($user);
    $this->post(route('ppl_forms.factory_cost.lines.store', $fixture['form']), factoryCostLinePayload($fixture['item'], [
        'source_reference' => null,
    ]))->assertSessionHasErrors('source_reference');

    $this->post(route('ppl_forms.factory_cost.lines.store', $fixture['form']), factoryCostLinePayload($fixture['item'], [
        'cost_type' => 'quote', 'quantity' => null, 'unit_cost' => null, 'exchange_rate_php' => null,
        'source_reference' => null, 'source_allocation_key' => null,
    ]))->assertRedirect();

    $this->get(route('ppl_forms.show', $fixture['form']))
        ->assertOk()->assertSee('Incomplete')->assertDontSee('₱0.00');
    $this->assertDatabaseHas('ppl_factory_cost_lines', ['ppl_form_id' => $fixture['form']->getKey(), 'quantity' => null, 'unit_cost' => null, 'exchange_rate_php' => null]);
});

it('rejects duplicate source allocations and records edits in the audit history', function () {
    $user = $this->signInBiddingUser('finance', 'MMC');
    $fixture = makePplFactoryCostFixture($user);
    $url = route('ppl_forms.factory_cost.lines.store', $fixture['form']);
    $payload = factoryCostLinePayload($fixture['item']);
    $this->post($url, $payload)->assertRedirect();
    $this->from(route('ppl_forms.edit', $fixture['form']))->post($url, $payload)->assertSessionHasErrors('source_allocation_key');

    $line = PplFactoryCostLine::query()->firstOrFail();
    $this->put(route('ppl_forms.factory_cost.lines.update', ['id' => $fixture['form']->getKey(), 'line' => $line->getKey()]), array_replace($payload, ['unit_cost' => '3.1000']))->assertRedirect();
    $this->assertDatabaseHas('admin_activity_logs', ['event' => 'ppl.factory_cost.updated', 'subject_id' => (string) $line->getKey()]);
    $log = DB::table('admin_activity_logs')->where('event', 'ppl.factory_cost.updated')->first();
    expect(json_decode($log->details, true)['before']['unit_cost'])->toBe('2.9900');
});

it('enforces finance authorization and company isolation for factory cost lines', function () {
    $user = $this->signInBiddingUser('user', 'MMC');
    $fixture = makePplFactoryCostFixture($user);
    $this->post(route('ppl_forms.factory_cost.lines.store', $fixture['form']), factoryCostLinePayload($fixture['item']))->assertForbidden();
    $this->get(route('finance.ppl.factory_costs.index'))->assertForbidden();
    $this->assertDatabaseCount('ppl_factory_cost_lines', 0);

    $otherCompany = Company::query()->create(['name' => 'Other MMC tenant', 'code' => 'MMC-OTHER', 'is_active' => true]);
    $otherForm = PplForm::query()->create([
        'company_id' => $otherCompany->company_id, 'project_code' => 'OTHER', 'lot_number' => 'Lot 1',
        'project_title' => 'Other company PPL', 'abc' => '100.00',
    ]);
    $finance = User::factory()->create(['username' => fake()->unique()->userName(), 'role' => 'finance']);
    $finance->assignRole(Role::findOrCreate('finance', 'web'));
    $finance->companies()->attach($user->currentCompany());
    $finance->companies()->attach($otherCompany);
    $this->actingAs($finance)->withSession(['company_id' => $user->currentCompany()->company_id]);
    $this->get(route('ppl_forms.edit', $otherForm))->assertNotFound();
});
