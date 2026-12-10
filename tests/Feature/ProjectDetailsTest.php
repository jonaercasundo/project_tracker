<?php

use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use App\Services\BillingDocumentStatusService;
use App\Services\ProjectDocumentOcr;
use App\Services\ProjectDrProgressReportService;
use App\Services\SchoolPdfExtractor;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProjectDetailsTestCase extends TestCase
{
    use RefreshDatabase;

    public function createApplication(): Application
    {
        $app = require Application::inferBasePath().'/bootstrap/app.php';
        $app->singleton(Kernel::class, ProjectDetailsConsoleKernel::class);
        $app->make(Kernel::class)->bootstrap();
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        RefreshDatabaseState::$migrated = false;
        RefreshDatabaseState::$inMemoryConnections = [];

        return $app;
    }

    protected function migrateFreshUsing(): array
    {
        return ['--path' => [
            'database/migrations/0001_01_01_000000_create_users_table.php',
            'database/migrations/2026_06_15_081615_create_permission_tables.php',
            'database/migrations/2026_09_02_024221_create_companies_table.php',
            'database/migrations/2026_09_02_024448_create_company_user_table.php',
        ]];
    }

    protected function setUp(): void
    {
        parent::setUp();
        require __DIR__.'/../Fixtures/jarvis_schema.php';
        (require database_path('migrations/2026_10_16_093347_add_notice_of_award_date_to_projects_table.php'))->up();
        Schema::create('AR_settings', function (Blueprint $table): void {
            $table->integer('project_id');
            foreach (['project_name', 'company', 'client', 'ar_company_footer', 'ar_address_footer', 'ar_contact_footer', 'ar_logo'] as $column) {
                $table->string($column)->nullable();
            }
            foreach (['display_label', 'display_school_id', 'label_school_id', 'label_municipality', 'label_division', 'label_region'] as $column) {
                $table->integer($column)->nullable();
            }
        });
        Schema::create('package_content_quantity_changes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('package_id');
            $table->unsignedInteger('item_id');
            $table->integer('old_qty')->nullable();
            $table->integer('new_qty');
            $table->text('remarks');
            $table->unsignedInteger('changed_by_user_id')->nullable();
            $table->timestamp('changed_at')->useCurrent();
        });
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        RefreshDatabaseState::$migrated = false;
        RefreshDatabaseState::$inMemoryConnections = [];
    }
}

/** Avoid unrelated legacy console discovery, following the existing Jarvis test harness. */
class ProjectDetailsConsoleKernel extends Illuminate\Foundation\Console\Kernel
{
    protected function discoverCommands(): void {}
}

pest()->extend(ProjectDetailsTestCase::class);

function projectDetailsUser(string $companyCode = 'MMC', string $role = 'user'): User
{
    $user = User::factory()->create(['username' => fake()->unique()->userName(), 'role' => $role]);
    $user->assignRole(Role::findOrCreate($role, 'web'));
    $company = Company::firstOrCreate(['code' => $companyCode], ['name' => $companyCode, 'is_active' => true]);
    $user->companies()->attach($company);
    test()->actingAs($user)->withSession(['company_id' => $company->company_id]);

    return $user;
}

function projectDetailsFixtures(): void
{
    DB::table('projects')->insert([
        ['project_id' => 1, 'project_name' => 'Science', 'keystage' => 1],
        ['project_id' => 2, 'project_name' => 'Other', 'keystage' => 0],
    ]);
    DB::table('school')->insert([
        ['school_id' => '001', 'school_name' => 'Direct', 'project_id' => 1, 'address' => 'Special Street', 'region' => 'North', 'division' => 'A', 'municipality' => 'Town A'],
        ['school_id' => '002', 'school_name' => 'Delivery', 'project_id' => 2, 'address' => 'Road', 'region' => 'South', 'division' => 'B', 'municipality' => 'Town B'],
        ['school_id' => '003', 'school_name' => 'Outside', 'project_id' => 2, 'address' => 'Road', 'region' => 'North', 'division' => 'A', 'municipality' => 'Town C'],
    ]);
    DB::table('deliveries')->insert([
        ['project_id' => 1, 'school_id' => '001'],
        ['project_id' => 1, 'school_id' => '002'],
        ['project_id' => 1, 'school_id' => '002'],
    ]);
    DB::table('lot')->insert([
        ['lot_id' => 1, 'project_id' => 1, 'lot_name' => 'Lot A'],
        ['lot_id' => 2, 'project_id' => 1, 'lot_name' => 'Lot B'],
        ['lot_id' => 3, 'project_id' => 2, 'lot_name' => 'Other lot'],
    ]);
    DB::table('keystage')->insert(['keystage_id' => 1, 'lot_id' => 2, 'keystage_num' => 1, 'description' => 'Intermediate']);
    DB::table('package')->insert([
        ['package_id' => 1, 'package_num' => 1, 'lot_id' => 1, 'keystage_id' => null],
        ['package_id' => 2, 'package_num' => 2, 'lot_id' => null, 'keystage_id' => 1],
        ['package_id' => 3, 'package_num' => 3, 'lot_id' => 3, 'keystage_id' => null],
    ]);
    DB::table('item')->insert([
        ['item_id' => 1, 'project_id' => 1, 'item_name' => 'Microscope'],
        ['item_id' => 2, 'project_id' => 2, 'item_name' => 'Other item'],
    ]);
}

it('previews School ID matches and only attaches unassigned schools to the selected project', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::table('school')->insert([
        'school_id' => '004', 'school_name' => 'Available School', 'project_id' => null,
        'municipality' => 'Town D', 'division' => 'D', 'region' => 'North',
    ]);

    $this->postJson(route('projects.schools-import.preview', ['project' => 1]), ['school_ids' => "004\n002\nmissing"])
        ->assertOk()->assertJsonPath('schools.0.status', 'matched')
        ->assertJsonPath('schools.0.school_name', 'Available School')
        ->assertJsonPath('schools.1.status', 'assigned_elsewhere')
        ->assertJsonPath('schools.2.status', 'not_found');

    $this->postJson(route('projects.schools-import.attach', ['project' => 1]), ['school_ids' => ['004', '002', 'missing']])
        ->assertOk()->assertJsonPath('added', 1)->assertJsonPath('already_added', 0);

    $this->assertDatabaseHas('school', ['school_id' => '004', 'project_id' => 1]);
    $this->assertDatabaseHas('school', ['school_id' => '002', 'project_id' => 2]);
    $this->assertDatabaseHas('school', ['school_id' => '003', 'project_id' => 2]);
});

it('uses the configured AI reader to extract school rows from PDF uploads', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::table('school')->insert([
        'school_id' => '004', 'school_name' => 'Available School', 'project_id' => null,
        'municipality' => 'Town D', 'division' => 'D', 'region' => 'North',
    ]);
    $extractor = Mockery::mock(SchoolPdfExtractor::class);
    $extractor->shouldReceive('extract')->once()->andReturn([['School ID' => 'unmatched-ocr-id']]);
    $this->app->instance(SchoolPdfExtractor::class, $extractor);
    config(['services.openai.key' => 'test-openai-key']);
    Http::fake([
        'api.openai.com/v1/responses' => Http::response([
            'output' => [[
                'type' => 'message',
                'content' => [['type' => 'output_text', 'text' => json_encode(['schools' => [[
                    'School ID' => '004', 'School Name' => 'Available School', 'Municipality' => 'Town D', 'Division' => 'D', 'Region' => 'North',
                ]]])]],
            ]],
            'usage' => ['input_tokens' => 42, 'output_tokens' => 18],
        ]),
    ]);

    $this->postJson(route('projects.schools-import.preview', ['project' => 1]), [
        'file' => UploadedFile::fake()->create('school-list.pdf', 1, 'application/pdf'),
    ])->assertOk()->assertJsonPath('schools.0.school_id', '004')
        ->assertJsonPath('schools.0.status', 'matched')->assertJsonPath('schools.0.matched_by', 'school_id');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.openai.com/v1/responses'
        && $request['input'][0]['content'][1]['type'] === 'input_file'
        && $request['input'][0]['content'][1]['detail'] === 'high'
        && str_starts_with($request['input'][0]['content'][1]['file_data'], 'data:application/pdf;base64,'));
});

it('uses OCR results without an AI request when OCR finds school rows', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::table('school')->insert([
        'school_id' => '004', 'school_name' => 'Available School', 'project_id' => null,
        'municipality' => 'Town D', 'division' => 'D', 'region' => 'North',
    ]);
    $extractor = Mockery::mock(SchoolPdfExtractor::class);
    $extractor->shouldReceive('extract')->once()->andReturn([['School ID' => '004']]);
    $this->app->instance(SchoolPdfExtractor::class, $extractor);
    config(['ai_assistant.enabled' => false, 'services.openai.key' => null]);

    $this->postJson(route('projects.schools-import.preview', ['project' => 1]), [
        'file' => UploadedFile::fake()->create('school-list.pdf', 1, 'application/pdf'),
    ])->assertOk()->assertJsonPath('reader', 'ocr')->assertJsonPath('schools.0.school_id', '004');

    Http::assertNothingSent();
});

it('shows an insufficient credits message when OCR fails and OpenAI has no credits', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $extractor = Mockery::mock(SchoolPdfExtractor::class);
    $extractor->shouldReceive('extract')->once()->andReturn([]);
    $this->app->instance(SchoolPdfExtractor::class, $extractor);
    config(['services.openai.key' => 'test-openai-key']);
    Http::fake([
        'api.openai.com/v1/responses' => Http::response([
            'error' => ['code' => 'credit_balance_exhausted', 'message' => 'insufficient credit'],
        ], 429),
    ]);

    $this->postJson(route('projects.schools-import.preview', ['project' => 1]), [
        'file' => UploadedFile::fake()->create('school-list.pdf', 1, 'application/pdf'),
    ])->assertStatus(429)->assertJsonPath('message', 'OpenAI API credits are insufficient to read this PDF. Ask an administrator to add API credits or use a funded OpenAI project.');
});

it('creates a lot from manually entered details', function () {
    projectDetailsUser();
    projectDetailsFixtures();

    $this->postJson(route('projects.lots.store', ['project' => 1]), [
        'lot_name' => 'Lot 9', 'contract_no' => 'CONTRACT-009', 'contract_price' => '1250.50',
    ])->assertCreated()->assertJsonPath('lot_name', 'Lot 9');

    $this->assertDatabaseHas('lot', [
        'project_id' => 1, 'lot_name' => 'Lot 9', 'contract_no' => 'CONTRACT-009', 'contract_price' => '1250.50',
    ]);
});

it('uses OCR to prefill lot details without requiring AI configuration', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $ocr = Mockery::mock(ProjectDocumentOcr::class);
    $ocr->shouldReceive('extract')->once()->andReturn("Lot No. 8\nContract No: CONTRACT-008\nContract Price: PHP 1,250.50");
    $this->app->instance(ProjectDocumentOcr::class, $ocr);
    config(['ai_assistant.enabled' => false, 'services.openai.key' => null]);

    $this->postJson(route('projects.lots.scan', ['project' => 1]), [
        'file' => UploadedFile::fake()->create('lot-document.pdf', 1, 'application/pdf'),
    ])->assertOk()->assertJsonPath('reader', 'ocr')->assertJsonPath('fields.lot_name', '8')
        ->assertJsonPath('fields.contract_no', 'CONTRACT-008')->assertJsonPath('fields.contract_price', '1250.50');

    Http::assertNothingSent();
});

it('uses AI for an image when OCR cannot read enough lot details', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $ocr = Mockery::mock(ProjectDocumentOcr::class);
    $ocr->shouldReceive('extract')->once()->andReturn('Lot 8');
    $this->app->instance(ProjectDocumentOcr::class, $ocr);
    config(['services.openai.key' => 'test-openai-key']);
    Http::fake([
        'api.openai.com/v1/responses' => Http::response([
            'output' => [[
                'type' => 'message',
                'content' => [['type' => 'output_text', 'text' => json_encode([
                    'lot_name' => '8', 'contract_no' => 'CONTRACT-008', 'contract_price' => '1250.50',
                ])]],
            ]],
            'usage' => ['input_tokens' => 32, 'output_tokens' => 10],
        ]),
    ]);

    $this->postJson(route('projects.lots.scan', ['project' => 1]), [
        'file' => UploadedFile::fake()->create('lot-document.png', 1, 'image/png'),
    ])->assertOk()->assertJsonPath('reader', 'ai')->assertJsonPath('fields.lot_name', '8');

    Http::assertSent(fn (Request $request): bool => $request['input'][0]['content'][1]['type'] === 'input_image'
        && $request['input'][0]['content'][1]['detail'] === 'high');
});

it('uses the AI file reader for a PDF when OCR cannot read enough lot details', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $ocr = Mockery::mock(ProjectDocumentOcr::class);
    $ocr->shouldReceive('extract')->once()->andReturn('Lot 8');
    $this->app->instance(ProjectDocumentOcr::class, $ocr);
    config(['services.openai.key' => 'test-openai-key']);
    Http::fake([
        'api.openai.com/v1/responses' => Http::response([
            'output' => [[
                'type' => 'message',
                'content' => [['type' => 'output_text', 'text' => json_encode([
                    'lot_name' => '8', 'contract_no' => 'CONTRACT-008', 'contract_price' => '1250.50',
                ])]],
            ]],
            'usage' => ['input_tokens' => 32, 'output_tokens' => 10],
        ]),
    ]);

    $this->postJson(route('projects.lots.scan', ['project' => 1]), [
        'file' => UploadedFile::fake()->create('lot-document.pdf', 1, 'application/pdf'),
    ])->assertOk()->assertJsonPath('reader', 'ai')->assertJsonPath('fields.lot_name', '8');

    Http::assertSent(fn (Request $request): bool => $request['input'][0]['content'][1]['type'] === 'input_file'
        && $request['input'][0]['content'][1]['detail'] === 'high');
});

it('shows the OpenAI insufficient credit error for lot document scanning', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $ocr = Mockery::mock(ProjectDocumentOcr::class);
    $ocr->shouldReceive('extract')->once()->andReturn('Lot 8');
    $this->app->instance(ProjectDocumentOcr::class, $ocr);
    config(['services.openai.key' => 'test-openai-key']);
    Http::fake([
        'api.openai.com/v1/responses' => Http::response([
            'error' => ['code' => 'credit_balance_exhausted', 'message' => 'insufficient credit'],
        ], 429),
    ]);

    $this->postJson(route('projects.lots.scan', ['project' => 1]), [
        'file' => UploadedFile::fake()->create('lot-document.pdf', 1, 'application/pdf'),
    ])->assertStatus(429)->assertJsonPath('message', 'OpenAI API credits are insufficient to read this document. Ask an administrator to add API credits or use a funded OpenAI project.');
});

it('creates a keystage from manually entered details and keeps it within the project lot', function () {
    projectDetailsUser();
    projectDetailsFixtures();

    $this->postJson(route('projects.keystages.store', ['project' => 1]), [
        'lot_id' => 1, 'keystage_num' => 5, 'description' => 'Grade 4 to Grade 6',
    ])->assertCreated()->assertJsonPath('keystage_id', 2);

    $this->assertDatabaseHas('keystage', [
        'lot_id' => 1, 'keystage_num' => 5, 'description' => 'Grade 4 to Grade 6',
    ]);

    $this->postJson(route('projects.keystages.store', ['project' => 1]), [
        'lot_id' => 3, 'keystage_num' => 6,
    ])->assertNotFound();
});

it('uses OCR to prefill keystage details without requiring AI configuration', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $ocr = Mockery::mock(ProjectDocumentOcr::class);
    $ocr->shouldReceive('extract')->once()->andReturn("Lot A\nKeystage 5 - Grade 4 to Grade 6");
    $this->app->instance(ProjectDocumentOcr::class, $ocr);
    config(['ai_assistant.enabled' => false, 'services.openai.key' => null]);

    $this->postJson(route('projects.keystages.scan', ['project' => 1]), [
        'file' => UploadedFile::fake()->create('keystage.pdf', 1, 'application/pdf'),
    ])->assertOk()->assertJsonPath('reader', 'ocr')->assertJsonPath('fields.lot_name', 'A')
        ->assertJsonPath('fields.keystage_num', '5')->assertJsonPath('fields.description', 'Grade 4 to Grade 6');

    Http::assertNothingSent();
});

it('uses the AI reader for an image when OCR cannot read enough keystage details', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $ocr = Mockery::mock(ProjectDocumentOcr::class);
    $ocr->shouldReceive('extract')->once()->andReturn('Lot A');
    $this->app->instance(ProjectDocumentOcr::class, $ocr);
    config(['services.openai.key' => 'test-openai-key']);
    Http::fake([
        'api.openai.com/v1/responses' => Http::response([
            'output' => [[
                'type' => 'message',
                'content' => [['type' => 'output_text', 'text' => json_encode([
                    'lot_name' => 'A', 'keystage_num' => '5', 'description' => 'Grade 4 to Grade 6',
                ])]],
            ]],
            'usage' => ['input_tokens' => 32, 'output_tokens' => 10],
        ]),
    ]);

    $this->postJson(route('projects.keystages.scan', ['project' => 1]), [
        'file' => UploadedFile::fake()->image('keystage.png'),
    ])->assertOk()->assertJsonPath('reader', 'ai')->assertJsonPath('fields.keystage_num', '5');

    Http::assertSent(fn (Request $request): bool => $request['input'][0]['content'][1]['type'] === 'input_image'
        && $request['input'][0]['content'][1]['detail'] === 'high');
});

it('shows an insufficient-credit message when AI keystage reading is needed', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $ocr = Mockery::mock(ProjectDocumentOcr::class);
    $ocr->shouldReceive('extract')->once()->andReturn('Lot A');
    $this->app->instance(ProjectDocumentOcr::class, $ocr);
    config(['services.openai.key' => 'test-openai-key']);
    Http::fake([
        'api.openai.com/v1/responses' => Http::response([
            'error' => ['code' => 'credit_balance_exhausted', 'message' => 'insufficient credit'],
        ], 429),
    ]);

    $this->postJson(route('projects.keystages.scan', ['project' => 1]), [
        'file' => UploadedFile::fake()->create('keystage.pdf', 1, 'application/pdf'),
    ])->assertStatus(429)->assertJsonPath('message', 'OpenAI API credits are insufficient to read this document. Ask an administrator to add API credits or use a funded OpenAI project.');
});

it('adds project items from manual entry and rejects oversized item batches', function () {
    projectDetailsUser();
    projectDetailsFixtures();

    $this->postJson(route('projects.items.store', ['project' => 1]), [
        'items' => [
            ['item_name' => 'Microscope stand', 'description' => 'Adjustable', 'unit' => 'Each', 'price' => '225.50', 'supplier_price' => '180.00'],
            ['item_name' => 'Glass slide', 'item_type' => 'Laboratory', 'unit' => 'Box'],
        ],
    ])->assertCreated()->assertJsonPath('created', 2);

    $this->assertDatabaseHas('item', [
        'project_id' => 1, 'item_name' => 'Microscope stand', 'unit' => 'Each', 'price' => '225.50', 'supplier_price' => '180.00',
    ]);
    $this->assertDatabaseHas('item', ['project_id' => 1, 'item_name' => 'Glass slide']);

    $this->postJson(route('projects.items.store', ['project' => 1]), [
        'items' => array_fill(0, 501, ['item_name' => 'Extra item']),
    ])->assertUnprocessable();
});

it('returns active catalog matches for the searchable project item name dropdown', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::table('items')->insert([
        ['item_id' => 'SCALE-0001', 'code_prefix' => 'SCALE', 'item_name' => 'Digital scale', 'description' => 'Precision scale', 'unit' => 'Each', 'price' => 450, 'supplier_price' => 390, 'active' => true],
        ['item_id' => 'SCALE-0002', 'code_prefix' => 'SCALE', 'item_name' => 'Platform scale', 'description' => null, 'unit' => 'Each', 'price' => 900, 'supplier_price' => 700, 'active' => false],
    ]);

    $this->getJson(route('projects.items.options', ['project' => 1, 'q' => 'digital']))
        ->assertOk()->assertJsonCount(1, 'options')->assertJsonPath('options.0.item_name', 'Digital scale')
        ->assertJsonPath('options.0.unit', 'Each')->assertJsonPath('options.0.price', '450.00');

    $this->getJson(route('projects.items.options', ['project' => 1, 'q' => 'microscope']))
        ->assertOk()->assertJsonPath('options.0.item_name', 'Microscope');
});

it('returns searchable project numbers and autofill details from MMC and legacy billing documents', function () {
    $user = projectDetailsUser();
    projectDetailsFixtures();
    Schema::create('project_information', function (Blueprint $table): void {
        $table->id();
        $table->unsignedInteger('company_id')->nullable();
        $table->string('project_id')->unique();
        $table->string('project_code')->nullable();
        $table->string('project_id_no')->nullable();
        $table->string('project_name');
        $table->string('reference_no')->nullable();
        $table->decimal('contract_amount', 15, 2)->nullable();
        $table->decimal('approved_budget_contract_abc', 15, 2)->nullable();
        $table->string('procuring_entity')->nullable();
        $table->date('notice_of_award_date')->nullable();
        $table->date('start_date')->nullable();
        $table->date('end_date')->nullable();
        $table->string('status')->nullable();
    });
    DB::table('project_information')->insert([
        'company_id' => $user->currentCompany()->company_id,
        'project_id' => 'TX-2026-001',
        'project_code' => 'CONTRACT-001',
        'project_id_no' => 'PPL-001',
        'project_name' => 'Textbook supply project',
        'reference_no' => 'PHILGEPS-001',
        'contract_amount' => '150000.00',
        'approved_budget_contract_abc' => '175000.00',
        'procuring_entity' => 'Deped',
        'notice_of_award_date' => '2026-10-01',
        'start_date' => '2026-10-15',
        'end_date' => '2027-03-15',
        'status' => 'Awarded',
    ]);
    DB::table('project_information')->insert([
        'company_id' => $user->currentCompany()->company_id + 1,
        'project_id' => 'OTHER-001',
        'project_name' => 'Other company textbook project',
        'status' => 'Awarded',
    ]);
    DB::table('project_information')->insert([
        'project_id' => 'LEGACY-001',
        'project_name' => 'Legacy textbook project',
        'status' => 'Draft',
    ]);

    $this->getJson(route('projects.billing-project-options', ['q' => 'textbook']))
        ->assertOk()->assertJsonCount(1, 'options')
        ->assertJsonPath('options.0.id', 3)
        ->assertJsonPath('options.0.project_number', 'LEGACY-001')
        ->assertJsonPath('options.0.project_name', 'Legacy textbook project');

    $this->getJson(route('projects.billing-project-options', ['q' => 'TX-2026-001']))
        ->assertOk()->assertJsonCount(0, 'options');
});

it('uses OCR to prefill an item row without requiring AI configuration', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $ocr = Mockery::mock(ProjectDocumentOcr::class);
    $ocr->shouldReceive('extract')->once()->andReturn("Item Name: Digital scale\nDescription: Precision balance\nUnit: Each\nSelling Price: PHP 450.00\nSupplier Price: 390.00");
    $this->app->instance(ProjectDocumentOcr::class, $ocr);
    config(['ai_assistant.enabled' => false, 'services.openai.key' => null]);

    $this->postJson(route('projects.items.scan', ['project' => 1]), [
        'file' => UploadedFile::fake()->image('items.png'),
    ])->assertOk()->assertJsonPath('reader', 'ocr')->assertJsonPath('items.0.item_name', 'Digital scale')
        ->assertJsonPath('items.0.description', 'Precision balance')->assertJsonPath('items.0.price', '450.00');

    Http::assertNothingSent();
});

it('reads OCR text from a tabular item list before invoking AI', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $ocr = Mockery::mock(ProjectDocumentOcr::class);
    $ocr->shouldReceive('extract')->once()->andReturn("ITEM NAME          DESCRIPTION          UNIT        SELLING PRICE\nDigital scale     Precision balance    Each        450.00\nGraduated cylinder    Class A              Piece       82.50");
    $this->app->instance(ProjectDocumentOcr::class, $ocr);
    config(['ai_assistant.enabled' => false, 'services.openai.key' => null]);

    $this->postJson(route('projects.items.scan', ['project' => 1]), [
        'file' => UploadedFile::fake()->create('item-list.pdf', 1, 'application/pdf'),
    ])->assertOk()->assertJsonPath('reader', 'ocr')->assertJsonPath('items.0.item_name', 'Digital scale')
        ->assertJsonPath('items.1.item_name', 'Graduated cylinder')->assertJsonPath('items.0.price', '450.00');

    Http::assertNothingSent();
});

it('uses the AI document reader for item rows when OCR cannot identify an item name', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $ocr = Mockery::mock(ProjectDocumentOcr::class);
    $ocr->shouldReceive('extract')->once()->andReturn('Item Name:');
    $this->app->instance(ProjectDocumentOcr::class, $ocr);
    config(['services.openai.key' => 'test-openai-key']);
    Http::fake([
        'api.openai.com/v1/responses' => Http::response([
            'output' => [[
                'type' => 'message',
                'content' => [['type' => 'output_text', 'text' => json_encode(['items' => [
                    ['item_name' => 'Digital scale', 'description' => 'Precision balance', 'unit' => 'Each', 'price' => '450.00'],
                    ['item_name' => 'Graduated cylinder', 'unit' => 'Piece', 'supplier_price' => '82.50'],
                ]])]],
            ]],
            'usage' => ['input_tokens' => 32, 'output_tokens' => 20],
        ]),
    ]);

    $this->postJson(route('projects.items.scan', ['project' => 1]), [
        'file' => UploadedFile::fake()->create('item-list.pdf', 1, 'application/pdf'),
    ])->assertOk()->assertJsonPath('reader', 'ai')->assertJsonPath('items.0.item_name', 'Digital scale')
        ->assertJsonPath('items.1.item_name', 'Graduated cylinder');

    Http::assertSent(fn (Request $request): bool => $request['input'][0]['content'][1]['type'] === 'input_file'
        && $request['input'][0]['content'][1]['detail'] === 'high');
});

it('reports insufficient AI credits when the item document needs AI reading', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $ocr = Mockery::mock(ProjectDocumentOcr::class);
    $ocr->shouldReceive('extract')->once()->andReturn('');
    $this->app->instance(ProjectDocumentOcr::class, $ocr);
    config(['services.openai.key' => 'test-openai-key']);
    Http::fake([
        'api.openai.com/v1/responses' => Http::response([
            'error' => ['code' => 'credit_balance_exhausted', 'message' => 'insufficient credit'],
        ], 429),
    ]);

    $this->postJson(route('projects.items.scan', ['project' => 1]), [
        'file' => UploadedFile::fake()->create('item-list.pdf', 1, 'application/pdf'),
    ])->assertStatus(429)->assertJsonPath('message', 'OpenAI API credits are insufficient to read this document. Ask an administrator to add API credits or use a funded OpenAI project.');
});

it('adds project packages manually and prevents mismatched lot and keystage assignments', function () {
    projectDetailsUser();
    projectDetailsFixtures();

    $this->postJson(route('projects.packages.store', ['project' => 1]), [
        'packages' => [
            ['package_num' => 8, 'lot_id' => 2, 'keystage_id' => 1, 'description' => 'Intermediate kits'],
            ['package_num' => 9, 'lot_id' => 1, 'package_code' => 'PKG-009', 'package_type' => 'Science'],
        ],
    ])->assertCreated()->assertJsonPath('created', 2);

    $this->assertDatabaseHas('package', ['package_num' => 8, 'lot_id' => 2, 'keystage_id' => 1]);
    $this->assertDatabaseHas('package', ['package_num' => 9, 'lot_id' => 1]);

    $this->postJson(route('projects.packages.store', ['project' => 1]), [
        'packages' => [['package_num' => 10, 'lot_id' => 1, 'keystage_id' => 1]],
    ])->assertUnprocessable();
});

it('uses OCR to prefill package rows without requiring AI configuration', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $ocr = Mockery::mock(ProjectDocumentOcr::class);
    $ocr->shouldReceive('extract')->once()->andReturn("Package Number: 8\nLot: Lot A\nKeystage: 2\nDescription: Science materials\nPackage Code: PKG-008");
    $this->app->instance(ProjectDocumentOcr::class, $ocr);
    config(['ai_assistant.enabled' => false, 'services.openai.key' => null]);

    $this->postJson(route('projects.packages.scan', ['project' => 1]), [
        'file' => UploadedFile::fake()->image('packages.png'),
    ])->assertOk()->assertJsonPath('reader', 'ocr')->assertJsonPath('packages.0.package_num', '8')
        ->assertJsonPath('packages.0.lot_name', 'Lot A')->assertJsonPath('packages.0.keystage_num', '2');

    Http::assertNothingSent();
});

it('uses AI to read package rows when OCR cannot read package assignments', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $ocr = Mockery::mock(ProjectDocumentOcr::class);
    $ocr->shouldReceive('extract')->once()->andReturn('Packages and project details');
    $this->app->instance(ProjectDocumentOcr::class, $ocr);
    config(['services.openai.key' => 'test-openai-key']);
    Http::fake([
        'api.openai.com/v1/responses' => Http::response([
            'output' => [[
                'type' => 'message',
                'content' => [['type' => 'output_text', 'text' => json_encode(['packages' => [
                    ['package_num' => '8', 'lot_name' => 'Lot A', 'keystage_num' => '2', 'description' => 'Science materials'],
                    ['package_num' => '9', 'lot_name' => 'Lot B', 'package_code' => 'PKG-009'],
                ]])]],
            ]],
            'usage' => ['input_tokens' => 32, 'output_tokens' => 20],
        ]),
    ]);

    $this->postJson(route('projects.packages.scan', ['project' => 1]), [
        'file' => UploadedFile::fake()->create('package-list.pdf', 1, 'application/pdf'),
    ])->assertOk()->assertJsonPath('reader', 'ai')->assertJsonPath('packages.0.package_num', '8')
        ->assertJsonPath('packages.1.lot_name', 'Lot B');

    Http::assertSent(fn (Request $request): bool => $request['input'][0]['content'][1]['type'] === 'input_file'
        && $request['input'][0]['content'][1]['detail'] === 'high');
});

it('shows insufficient AI credits when package documents need AI reading', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $ocr = Mockery::mock(ProjectDocumentOcr::class);
    $ocr->shouldReceive('extract')->once()->andReturn('');
    $this->app->instance(ProjectDocumentOcr::class, $ocr);
    config(['services.openai.key' => 'test-openai-key']);
    Http::fake([
        'api.openai.com/v1/responses' => Http::response([
            'error' => ['code' => 'credit_balance_exhausted', 'message' => 'insufficient credit'],
        ], 429),
    ]);

    $this->postJson(route('projects.packages.scan', ['project' => 1]), [
        'file' => UploadedFile::fake()->create('package-list.pdf', 1, 'application/pdf'),
    ])->assertStatus(429)->assertJsonPath('message', 'OpenAI API credits are insufficient to read this document. Ask an administrator to add API credits or use a funded OpenAI project.');
});

function projectBiddingEvidenceFixtures(bool $withEvidence = true): void
{
    Schema::create('project_information', function (Blueprint $table): void {
        $table->id();
        $table->string('project_id')->nullable();
        $table->string('project_code')->nullable();
        $table->text('project_name')->nullable();
        $table->string('status')->nullable();
        $table->date('notice_of_award_date')->nullable();
    });
    $projectInformationId = DB::table('project_information')->insertGetId([
        'project_id' => '1',
        'project_code' => 'SME-2025',
        'project_name' => 'Science procurement',
        'status' => 'Awarded',
        'notice_of_award_date' => '2026-09-01',
    ]);
    Schema::create('lots', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('project_id');
        $table->string('lot_no')->nullable();
        $table->timestamps();
    });
    $lotTwoId = DB::table('lots')->insertGetId(['project_id' => $projectInformationId, 'lot_no' => 'Lot 2']);
    $lotThreeId = DB::table('lots')->insertGetId(['project_id' => $projectInformationId, 'lot_no' => 'Lot 3']);
    Schema::create('bidding_documents', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('project_information_id');
        $table->unsignedBigInteger('folder_id')->nullable();
        $table->string('display_name');
        $table->string('original_name');
        $table->string('stored_name');
        $table->string('storage_disk');
        $table->string('storage_path');
        $table->string('mime_type');
        $table->string('extension');
        $table->unsignedBigInteger('file_size');
        $table->text('description')->nullable();
        $table->integer('uploaded_by')->nullable();
        $table->unsignedInteger('version')->default(1);
        $table->timestamp('uploaded_at')->nullable();
        $table->timestamps();
    });
    $noaDocumentId = DB::table('bidding_documents')->insertGetId([
        'project_information_id' => $projectInformationId,
        'display_name' => 'Signed NOA',
        'original_name' => 'noa.pdf',
        'stored_name' => 'private-noa.pdf',
        'storage_disk' => 'local',
        'storage_path' => 'private/noa.pdf',
        'mime_type' => 'application/pdf',
        'extension' => 'pdf',
        'file_size' => 100,
        'version' => 1,
        'uploaded_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $ntpDocumentId = DB::table('bidding_documents')->insertGetId([
        'project_information_id' => $projectInformationId,
        'display_name' => 'Signed NTP',
        'original_name' => 'ntp.pdf',
        'stored_name' => 'private-ntp.pdf',
        'storage_disk' => 'local',
        'storage_path' => 'private/ntp.pdf',
        'mime_type' => 'application/pdf',
        'extension' => 'pdf',
        'file_size' => 100,
        'version' => 1,
        'uploaded_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('bidding_documents')->insert([
        'project_information_id' => $projectInformationId,
        'display_name' => 'Contract attachment',
        'original_name' => 'contract.pdf',
        'stored_name' => 'private-contract.pdf',
        'storage_disk' => 'local',
        'storage_path' => 'private/contract.pdf',
        'mime_type' => 'application/pdf',
        'extension' => 'pdf',
        'file_size' => 100,
        'description' => 'Contract processing document',
        'version' => 1,
        'uploaded_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Schema::create('project_lifecycle_tracks', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('company_id');
        $table->integer('project_id');
        $table->unsignedBigInteger('project_information_id');
        $table->integer('legacy_lot_id')->nullable();
        $table->unsignedBigInteger('bidding_lot_id')->nullable();
        $table->timestamps();
    });
    Schema::create('project_lifecycle_events', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('project_lifecycle_track_id');
        $table->integer('actor_user_id')->nullable();
        $table->string('event_type');
        $table->string('from_stage')->nullable();
        $table->string('to_stage')->nullable();
        $table->string('outcome')->nullable();
        $table->text('note')->nullable();
        $table->json('metadata')->nullable();
        $table->timestamp('created_at')->nullable();
    });

    if (! $withEvidence) {
        return;
    }

    $companyId = DB::table('companies')->where('code', 'MMC')->value('company_id');
    $actorId = auth()->id();
    $lotTwoTrackId = DB::table('project_lifecycle_tracks')->insertGetId([
        'company_id' => $companyId,
        'project_id' => 1,
        'project_information_id' => $projectInformationId,
        'bidding_lot_id' => $lotTwoId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('project_lifecycle_tracks')->insert([
        'company_id' => $companyId,
        'project_id' => 1,
        'project_information_id' => $projectInformationId,
        'bidding_lot_id' => $lotThreeId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('project_lifecycle_events')->insert([
        [
            'project_lifecycle_track_id' => $lotTwoTrackId,
            'actor_user_id' => $actorId,
            'event_type' => 'noa_verified',
            'from_stage' => 'Evaluation',
            'to_stage' => 'Awarded',
            'note' => 'NOA reviewed and verified',
            'metadata' => json_encode(['reference' => 'NOA-778', 'document_id' => $noaDocumentId, 'verified_by' => $actorId, 'event_date' => '2026-09-01', 'award_amount' => '100.12']),
            'created_at' => now()->subDay(),
        ],
        [
            'project_lifecycle_track_id' => $lotTwoTrackId,
            'actor_user_id' => $actorId,
            'event_type' => 'ntp_verified',
            'from_stage' => 'Awarded',
            'to_stage' => 'Implementation',
            'note' => 'NTP reviewed and verified',
            'metadata' => json_encode(['reference' => 'NTP-445', 'document_id' => $ntpDocumentId, 'verified_by' => $actorId, 'event_date' => '2026-09-05', 'effectivity_date' => '2026-09-10']),
            'created_at' => now(),
        ],
    ]);
}

it('renders SQL summaries without querying or rendering large detail collections', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::enableQueryLog();

    $response = $this->get('/projects/1');

    $response->assertOk()->assertViewHas('schoolCount', 2)->assertViewHas('itemCount', 1)
        ->assertViewHas('packageCount', 2)->assertViewHas('lotCount', 2)->assertViewHas('keystageCount', 1)
        ->assertSee('Lot A')->assertSee('Intermediate')->assertDontSee('Microscope')->assertDontSee('data-school-id=', false);
    $queries = collect(DB::getQueryLog())->pluck('query');
    expect($queries->filter(fn (string $sql): bool => preg_match('/select \* from "(school|item|package|deliveries)"/i', $sql))->all())->toBe([]);
});

it('shows verified NOA and NTP references with per-lot evidence and protected document actions', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    projectBiddingEvidenceFixtures();

    $response = $this->get('/projects/1');

    $response->assertOk()
        ->assertSee('Bidding Documents &amp; Award References', false)
        ->assertSee('Bidding record #1')
        ->assertSee('Lot 2')
        ->assertSee('Lot 3')
        ->assertSee('NOA-778')
        ->assertSee('NTP-445')
        ->assertSee('2026-09-10')
        ->assertSee('Signed NOA')
        ->assertSee('Contract attachment')
        ->assertSee(route('project.bidding.documents.preview', [1, 1]), false)
        ->assertSee(route('project.bidding.documents.download', [1, 1]), false)
        ->assertSee('No verified delivery acceptance linked')
        ->assertDontSee('private/noa.pdf');

    projectDetailsUser('MI');
    $this->get('/project/bidding/1/documents/1/download')->assertForbidden();
});

it('explains when no bidding document or verified lifecycle evidence is linked', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    projectBiddingEvidenceFixtures(false);
    DB::table('bidding_documents')->delete();

    $this->get('/projects/1')
        ->assertOk()
        ->assertSee('No verified NOA recorded')
        ->assertSee('No verified NTP recorded')
        ->assertSee('Not yet uploaded.')
        ->assertSee('No verified NOA, NTP, or delivery acceptance evidence recorded for this scope.');
});

it('allows authorized MMC Finance users to read Project Details and gives them read-only document links', function () {
    projectDetailsUser('MMC', 'finance');
    projectDetailsFixtures();
    projectBiddingEvidenceFixtures();

    $this->get('/projects/1')
        ->assertOk()
        ->assertSee(route('bidding.documents.download', [1, 1]), false)
        ->assertDontSee(route('project.bidding.documents.download', [1, 1]), false)
        ->assertDontSee('Open Bidding record')
        ->assertDontSee('Project Setting');
});

it('keeps Project Details unavailable to users whose active company is not MMC', function () {
    projectDetailsFixtures();
    $this->get('/projects/1')->assertRedirect(route('login'));

    projectDetailsUser('MI');

    $this->get('/projects/1')->assertForbidden();
});

it('does not expose bidding evidence when the legacy project identifier matches multiple records', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    projectBiddingEvidenceFixtures();
    DB::table('project_information')->insert([
        'project_id' => '1',
        'project_code' => 'SME-2025-DUPLICATE',
        'project_name' => 'Ambiguous second bidding record',
        'status' => 'Awarded',
    ]);

    $this->get('/projects/1')
        ->assertOk()
        ->assertSee('No verified Bidding record is linked to this project.')
        ->assertDontSee('NOA-778')
        ->assertDontSee('Signed NOA')
        ->assertDontSee('private/noa.pdf');
});

it('includes direct and delivered schools once and applies SQL search and location filters', function () {
    projectDetailsUser();
    projectDetailsFixtures();

    $this->getJson('/projects/1/schools-data')->assertOk()->assertJsonPath('total', 2)->assertJsonPath('total_count', 2)->assertSee('Direct')->assertSee('Delivery')->assertDontSee('Outside');
    $this->getJson('/projects/1/schools-data?search=Special&region=North&division=A&municipality=Town%20A')
        ->assertJsonPath('total', 1)->assertSee('Direct')->assertDontSee('Delivery');
    $this->getJson('/projects/1/schools-data?search=Delivery&region=North')->assertJsonPath('total', 0);
    $this->getJson('/projects/1/schools-data?search=%27%20OR%201%3D1--')->assertJsonPath('total', 0);
});

it('returns project scoped dependent location options', function () {
    projectDetailsUser();
    projectDetailsFixtures();

    $this->getJson('/projects/1/detail-options?section=schools&level=region')->assertExactJson(['options' => ['North', 'South']]);
    $this->getJson('/projects/1/detail-options?section=schools&level=division&region=North')->assertExactJson(['options' => ['A']]);
    $this->getJson('/projects/1/detail-options?section=schools&level=municipality&region=North&division=A')->assertExactJson(['options' => ['Town A']]);
});

it('filters items and packages using their actual schema and project membership', function () {
    projectDetailsUser();
    projectDetailsFixtures();

    $this->getJson('/projects/1/items-data?search=Microscope')->assertJsonPath('total', 1)->assertSee('Microscope')->assertDontSee('Other item');
    $this->getJson('/projects/1/packages-data')->assertJsonPath('total', 2)->assertSee('Package 1')->assertSee('Package 2')->assertDontSee('Package 3');
    $this->getJson('/projects/1/packages-data?lot=2&keystage=1&search=2')->assertJsonPath('total', 1)->assertSee('Package 2');
    $this->getJson('/projects/1/packages-data?search=Package%202')->assertJsonPath('total', 1)->assertSee('Package 2');
    $this->getJson('/projects/1/packages-data?lot=1&keystage=1')->assertJsonPath('total', 0);
    $this->getJson('/projects/1/detail-options?section=items')->assertExactJson(['options' => []]);
    $this->getJson('/projects/1/items-data?item_type=Unknown')->assertJsonPath('total', 0);
    $this->getJson('/projects/1/packages-data?package_type=Unknown')->assertJsonPath('total', 0);
});

it('opens the selected lot from the Lots list and prefills its own edit form', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::table('lot')->where('lot_id', 1)->update(['lot_name' => 'Lot 2', 'contract_no' => 'CONTRACT-2', 'contract_price' => '141821425.55']);
    DB::table('lot')->where('lot_id', 2)->update(['lot_name' => 'Lot 9', 'contract_no' => 'CONTRACT-9', 'contract_price' => '186633159.99']);

    $rows = $this->getJson('/projects/1/lots-data')->json('html');

    expect($rows)
        ->toContain(route('projects.lots.show', [1, 1]))
        ->toContain(route('projects.lots.edit', [1, 1]))
        ->toContain(route('projects.lots.show', [1, 2]))
        ->toContain(route('projects.lots.edit', [1, 2]));

    $this->get(route('projects.lots.show', [1, 2]))
        ->assertOk()
        ->assertSee('Lot 9')
        ->assertSee('CONTRACT-9')
        ->assertSee('&#8369;186,633,159.99', false)
        ->assertSee('Keystage 1')
        ->assertSee('Intermediate');

    $this->get(route('projects.lots.edit', [1, 2]))
        ->assertOk()
        ->assertSee('value="Lot 9"', false)
        ->assertSee('value="CONTRACT-9"', false)
        ->assertSee('value="186633159.99"', false)
        ->assertSee('value="1" checked', false);
});

it('updates only the selected lot and moves its selected keystage assignments', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::table('lot')->where('lot_id', 1)->update(['lot_name' => 'Lot 2', 'contract_no' => 'CONTRACT-2', 'contract_price' => '141821425.55']);
    DB::table('lot')->where('lot_id', 2)->update(['lot_name' => 'Lot 9', 'contract_no' => 'CONTRACT-9', 'contract_price' => '186633159.99']);
    DB::table('keystage')->insert(['keystage_id' => 2, 'lot_id' => 1, 'keystage_num' => 2, 'description' => 'Stage from Lot 2']);

    $response = $this->put(route('projects.lots.update', [1, 2]), [
        'lot_name' => 'Lot 9 Updated',
        'contract_no' => 'CONTRACT-9-UPDATED',
        'contract_price' => '200000000.25',
        'keystage_ids' => [1, 2],
    ]);

    $response->assertRedirect(route('projects.show', ['project' => 1, 'tab' => 'lots']))
        ->assertSessionHas('success', 'Lot updated successfully.');
    $this->assertDatabaseHas('lot', [
        'lot_id' => 2,
        'project_id' => 1,
        'lot_name' => 'Lot 9 Updated',
        'contract_no' => 'CONTRACT-9-UPDATED',
        'contract_price' => '200000000.25',
    ]);
    $this->assertDatabaseHas('lot', [
        'lot_id' => 1,
        'project_id' => 1,
        'lot_name' => 'Lot 2',
        'contract_no' => 'CONTRACT-2',
        'contract_price' => '141821425.55',
    ]);
    $this->assertDatabaseHas('keystage', ['keystage_id' => 2, 'lot_id' => 2]);
    $this->assertDatabaseHas('keystage', ['keystage_id' => 1, 'lot_id' => 2]);

    $rows = $this->getJson('/projects/1/lots-data')->json('html');
    expect($rows)->toContain('Lot 9 Updated')->toContain('200000000.25');
});

it('validates lot edits and rejects keystages from another project', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::table('lot')->where('lot_id', 2)->update(['contract_price' => '186633159.99']);
    DB::table('keystage')->insert(['keystage_id' => 3, 'lot_id' => 3, 'keystage_num' => 1, 'description' => 'Other project stage']);
    $editUrl = route('projects.lots.edit', [1, 2]);

    $this->from($editUrl)
        ->put(route('projects.lots.update', [1, 2]), [
            'lot_name' => '',
            'contract_price' => '-1',
        ])
        ->assertRedirect($editUrl)
        ->assertSessionHasErrors(['lot_name', 'contract_price']);

    $this->from($editUrl)
        ->put(route('projects.lots.update', [1, 2]), [
            'lot_name' => 'Lot B',
            'contract_price' => '100.00',
            'keystage_ids' => [3],
        ])
        ->assertRedirect($editUrl)
        ->assertSessionHasErrors('keystage_ids');

    $this->assertDatabaseHas('lot', ['lot_id' => 2, 'project_id' => 1, 'lot_name' => 'Lot B', 'contract_price' => '186633159.99']);
    $this->assertDatabaseHas('keystage', ['keystage_id' => 3, 'lot_id' => 3]);
});

it('updates only the selected project keystage and preserves fields omitted from the request', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::table('keystage')->insert(['keystage_id' => 3, 'lot_id' => 3, 'keystage_num' => 1, 'description' => 'Other project stage']);

    $this->put(route('projects.keystages.update', [1, 1]), [
        'keystage_num' => 3,
        'lot_id' => 1,
    ])->assertRedirect(route('projects.show', ['project' => 1, 'tab' => 'keystage']))
        ->assertSessionHas('success', 'Key Stage updated successfully.');

    $this->assertDatabaseHas('keystage', [
        'keystage_id' => 1,
        'lot_id' => 1,
        'keystage_num' => 3,
        'description' => 'Intermediate',
    ]);

    $this->put(route('projects.keystages.update', [1, 3]), [
        'keystage_num' => 5,
        'lot_id' => 1,
    ])->assertNotFound();

    $this->assertDatabaseHas('keystage', ['keystage_id' => 3, 'lot_id' => 3, 'keystage_num' => 1]);
});

it('validates keystage edits and prevents deletion while a package or delivery uses the stage', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::table('keystage')->insert(['keystage_id' => 3, 'lot_id' => 3, 'keystage_num' => 1, 'description' => 'Other project stage']);
    $deliveryId = DB::table('deliveries')->where('project_id', 1)->value('delivery_id');
    DB::table('deliveries')->where('delivery_id', $deliveryId)->update(['keystage_id' => 1]);

    $this->from(route('projects.show', ['project' => 1, 'tab' => 'keystage']))
        ->put(route('projects.keystages.update', [1, 1]), ['keystage_num' => 0, 'lot_id' => 3])
        ->assertRedirect(route('projects.show', ['project' => 1, 'tab' => 'keystage']))
        ->assertSessionHasErrors('keystage_num');

    $this->from(route('projects.show', ['project' => 1, 'tab' => 'keystage']))
        ->put(route('projects.keystages.update', [1, 1]), ['keystage_num' => 2, 'lot_id' => 3])
        ->assertRedirect(route('projects.show', ['project' => 1, 'tab' => 'keystage']))
        ->assertSessionHasErrors('lot_id');

    $this->delete(route('projects.keystages.destroy', [1, 1]))
        ->assertRedirect(route('projects.show', ['project' => 1, 'tab' => 'keystage']))
        ->assertSessionHas('error');

    $this->assertDatabaseHas('keystage', ['keystage_id' => 1]);

    DB::table('package')->where('keystage_id', 1)->update(['keystage_id' => null]);
    $this->delete(route('projects.keystages.destroy', [1, 1]))
        ->assertRedirect(route('projects.show', ['project' => 1, 'tab' => 'keystage']))
        ->assertSessionHas('error');

    DB::table('deliveries')->where('keystage_id', 1)->update(['keystage_id' => null]);
    $this->delete(route('projects.keystages.destroy', [1, 1]))
        ->assertRedirect(route('projects.show', ['project' => 1, 'tab' => 'keystage']))
        ->assertSessionHas('success', 'Key Stage deleted successfully.');

    $this->assertDatabaseMissing('keystage', ['keystage_id' => 1]);
});

it('shows a package key stage label and retains the project-scoped key stage filter', function () {
    projectDetailsUser();
    projectDetailsFixtures();

    $allPackages = $this->getJson('/projects/1/packages-data')->assertOk();
    $allPackages->assertSee('Key Stage 1')->assertSee('No Key Stage assigned');

    $filteredPackages = $this->getJson('/projects/1/packages-data?keystage=1')->assertOk();
    $filteredPackages->assertJsonPath('total', 1)->assertSee('Key Stage 1')->assertDontSee('No Key Stage assigned');
});

it('views and edits quantities for the selected package item assignments', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::table('package_content')->insert([
        ['package_id' => 1, 'item_id' => 1, 'qty' => 4],
        ['package_id' => 2, 'item_id' => 1, 'qty' => 2],
    ]);

    $showUrl = route('projects.packages.show', [1, 2]);
    $editUrl = route('projects.packages.edit', [1, 2]);

    $this->get($showUrl)->assertOk()
        ->assertSee('Lot B')->assertSee('Key Stage 1')->assertSee('Intermediate')
        ->assertSee('Microscope')->assertSee('2');
    $this->get($editUrl)->assertOk()
        ->assertSee('items[1]', false)->assertSee('value="2"', false);

    $this->put(route('projects.packages.update', [1, 2]), ['items' => [1 => 6]])
        ->assertRedirect($showUrl)->assertSessionHas('success');

    $this->assertDatabaseHas('package_content', ['package_id' => 2, 'item_id' => 1, 'qty' => 6]);
    $this->assertDatabaseHas('package_content', ['package_id' => 1, 'item_id' => 1, 'qty' => 4]);
    $this->get($showUrl)->assertOk()->assertSee('>6</td>', false);
});

it('validates package item quantities and records a reason when overriding delivery or billing history', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::table('package_content')->insert(['package_id' => 2, 'item_id' => 1, 'qty' => 2]);
    $editUrl = route('projects.packages.edit', [1, 2]);

    $this->from($editUrl)->put(route('projects.packages.update', [1, 2]), ['items' => [1 => '2.5']])
        ->assertRedirect($editUrl)->assertSessionHasErrors('items.1');
    $this->assertDatabaseHas('package_content', ['package_id' => 2, 'item_id' => 1, 'qty' => 2]);

    $deliveryId = DB::table('deliveries')->where('project_id', 1)->value('delivery_id');
    DB::table('deliveries')->where('delivery_id', $deliveryId)->update(['keystage_id' => 1]);
    $this->put(route('projects.packages.update', [1, 2]), ['items' => [1 => 5]])
        ->assertRedirect(route('projects.packages.show', [1, 2]))
        ->assertSessionHas('success');

    DB::table('package_status')->insert(['delivery_id' => $deliveryId, 'package_id' => 2, 'status' => 'pending']);
    $this->put(route('projects.packages.update', [1, 2]), ['items' => [1 => 6]])
        ->assertRedirect(route('projects.packages.show', [1, 2]))
        ->assertSessionHas('success');

    DB::table('package_status')->where('package_id', 2)->update(['status' => 'released']);
    $this->get($editUrl)->assertOk()
        ->assertSee('This package has transaction history')
        ->assertSee('name="remarks"', false)
        ->assertSee('name="items[1]"', false)
        ->assertDontSee('name="items[1]" type="number" min="0" max="2147483647" step="1" required value="6" disabled', false);
    $this->from($editUrl)->put(route('projects.packages.update', [1, 2]), ['items' => [1 => 7]])
        ->assertRedirect($editUrl)->assertSessionHasErrors('remarks');
    $this->put(route('projects.packages.update', [1, 2]), [
        'items' => [1 => 7],
        'remarks' => 'Approved change to match the revised package contents.',
    ])->assertRedirect(route('projects.packages.show', [1, 2]))
        ->assertSessionHas('success');

    DB::table('package_status')->where('package_id', 2)->update(['status' => 'pending']);
    DB::table('delivery_billing_records')->insert(['delivery_id' => $deliveryId, 'status' => 'pending_billing']);
    $this->put(route('projects.packages.update', [1, 2]), ['items' => [1 => 8]])
        ->assertRedirect(route('projects.packages.show', [1, 2]))
        ->assertSessionHas('success');

    DB::table('delivery_billing_records')->where('delivery_id', $deliveryId)->update(['status' => 'for_billing']);
    $this->from($editUrl)->put(route('projects.packages.update', [1, 2]), ['items' => [1 => 9]])
        ->assertRedirect($editUrl)->assertSessionHasErrors('remarks');
    $this->put(route('projects.packages.update', [1, 2]), [
        'items' => [1 => 9],
        'remarks' => 'Authorized correction; prior billing records must remain unchanged.',
    ])->assertRedirect(route('projects.packages.show', [1, 2]))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('package_content', ['package_id' => 2, 'item_id' => 1, 'qty' => 9]);
    $this->assertDatabaseHas('package_content_quantity_changes', [
        'package_id' => 2,
        'item_id' => 1,
        'old_qty' => 6,
        'new_qty' => 7,
        'remarks' => 'Approved change to match the revised package contents.',
    ]);
});

it('does not expose a package through another project route', function () {
    projectDetailsUser();
    projectDetailsFixtures();

    $this->get(route('projects.packages.show', [1, 3]))->assertNotFound();
    $this->get(route('projects.packages.edit', [1, 3]))->assertNotFound();
    $this->put(route('projects.packages.update', [1, 3]), ['items' => []])->assertNotFound();
});

it('edits package item quantities and rejects decimals or quantities with delivery history', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::table('package_content')->insert(['package_id' => 1, 'item_id' => 1, 'qty' => 4]);
    $editUrl = route('projects.items.edit', [1, 1]);

    $this->get($editUrl)->assertOk()->assertSee('Per-package item quantities')->assertSee('package_contents[1]', false);
    $this->put(route('projects.items.update', [1, 1]), [
        'item_name' => 'Direct updated',
        'package_contents' => [1 => 7],
    ])->assertRedirect(route('projects.show', ['project' => 1, 'tab' => 'items']))
        ->assertSessionHas('success', 'Item updated successfully.');
    $this->assertDatabaseHas('package_content', ['package_id' => 1, 'item_id' => 1, 'qty' => 7]);

    $this->from($editUrl)->put(route('projects.items.update', [1, 1]), [
        'item_name' => 'Direct updated',
        'package_contents' => [1 => '2.5'],
    ])->assertRedirect($editUrl)->assertSessionHasErrors('package_contents.1');
    $this->assertDatabaseHas('package_content', ['package_id' => 1, 'item_id' => 1, 'qty' => 7]);

    $deliveryId = DB::table('deliveries')->where('project_id', 1)->value('delivery_id');
    DB::table('deliveries')->where('delivery_id', $deliveryId)->update(['lot_id' => 1]);
    $this->put(route('projects.items.update', [1, 1]), [
        'item_name' => 'Direct updated',
        'package_contents' => [1 => 8],
    ])->assertRedirect(route('projects.show', ['project' => 1, 'tab' => 'items']))
        ->assertSessionHas('success');

    DB::table('deliveries')->where('delivery_id', $deliveryId)->update(['lot_id' => null]);
    DB::table('package_status')->insert(['delivery_id' => $deliveryId, 'package_id' => 1, 'status' => 'pending']);
    $this->put(route('projects.items.update', [1, 1]), [
        'item_name' => 'Direct updated',
        'package_contents' => [1 => 9],
    ])->assertRedirect(route('projects.show', ['project' => 1, 'tab' => 'items']))
        ->assertSessionHas('success');

    DB::table('package_status')->where('package_id', 1)->update(['status' => 'delivered']);
    $this->from($editUrl)->put(route('projects.items.update', [1, 1]), [
        'item_name' => 'Should roll back after package delivery',
        'package_contents' => [1 => 10],
    ])->assertRedirect($editUrl)->assertSessionHasErrors('package_contents.1');

    $this->assertDatabaseHas('package_content', ['package_id' => 1, 'item_id' => 1, 'qty' => 9]);
    $this->assertDatabaseHas('item', ['item_id' => 1, 'item_name' => 'Direct updated']);
});

it('keeps inline lot price saves scoped to the selected lot', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::table('lot')->where('lot_id', 1)->update(['contract_price' => '10.00']);
    DB::table('lot')->where('lot_id', 2)->update(['contract_price' => '20.00']);

    $this->putJson(route('projects.lots.contract-price', [1, 2]), ['contract_price' => '25.50'])
        ->assertOk()
        ->assertJsonPath('contract_price', '25.50');

    $this->assertDatabaseHas('lot', ['lot_id' => 1, 'project_id' => 1, 'contract_price' => '10.00']);
    $this->assertDatabaseHas('lot', ['lot_id' => 2, 'project_id' => 1, 'contract_price' => '25.50']);
});

it('does not expose a lot that belongs to another project', function () {
    projectDetailsUser();
    projectDetailsFixtures();

    $this->get(route('projects.lots.show', [1, 3]))->assertNotFound();
    $this->get(route('projects.lots.edit', [1, 3]))->assertNotFound();
    $this->put(route('projects.lots.update', [1, 3]), [
        'lot_name' => 'Changed',
        'contract_price' => '10.00',
    ])->assertNotFound();

    $this->assertDatabaseHas('lot', ['lot_id' => 3, 'project_id' => 2, 'lot_name' => 'Other lot']);
});

it('denies project lot actions to users outside the Project Details roles', function () {
    projectDetailsUser('MMC', 'Executive');
    projectDetailsFixtures();

    $this->get(route('projects.lots.show', [1, 1]))->assertForbidden();
    $this->get(route('projects.lots.edit', [1, 1]))->assertForbidden();
    $this->put(route('projects.lots.update', [1, 1]), [
        'lot_name' => 'Changed',
        'contract_price' => '10.00',
    ])->assertForbidden();

    $this->assertDatabaseHas('lot', ['lot_id' => 1, 'project_id' => 1, 'lot_name' => 'Lot A']);
});

it('links each item row to project-scoped view and edit pages', function () {
    projectDetailsUser();
    projectDetailsFixtures();

    $response = $this->getJson('/projects/1/items-data');

    $response->assertOk();

    expect($response->json('html'))
        ->toContain(route('projects.items.show', [1, 1]))
        ->toContain(route('projects.items.edit', [1, 1]))
        ->not->toContain(route('projects.items.show', [1, 2]))
        ->not->toContain(route('projects.items.edit', [1, 2]));
});

it('shows saved project item details and prefills its edit form', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::table('item')->where('item_id', 1)->update(['price' => '1250.50', 'supplier_price' => '900.00']);

    $this->get(route('projects.items.show', [1, 1]))
        ->assertOk()
        ->assertSee('Microscope')
        ->assertSee('Item Id')
        ->assertSee('Selling Price')
        ->assertSee('Supplier Price')
        ->assertSee("\u{20B1}1,250.50")
        ->assertSee("\u{20B1}900.00");

    $this->get(route('projects.items.edit', [1, 1]))
        ->assertOk()
        ->assertSee('name="item_name"', false)
        ->assertSee('value="Microscope"', false)
        ->assertSee('name="price"', false)
        ->assertSee('name="supplier_price"', false)
        ->assertSee('value="1250.50"', false)
        ->assertSee('value="900.00"', false);
});

it('saves a project item edit and returns to the Items tab', function () {
    projectDetailsUser();
    projectDetailsFixtures();

    $response = $this->put(route('projects.items.update', [1, 1]), [
        'item_name' => 'Microscope Updated',
        'unit' => 'piece',
        'price' => '1250.50',
        'supplier_price' => '900.00',
    ]);

    $response->assertRedirect(route('projects.show', ['project' => 1, 'tab' => 'items']))
        ->assertSessionHas('success', 'Item updated successfully.');
    $this->assertDatabaseHas('item', [
        'item_id' => 1,
        'project_id' => 1,
        'item_name' => 'Microscope Updated',
        'unit' => 'piece',
        'price' => '1250.50',
        'supplier_price' => '900.00',
    ]);

    $rows = $this->getJson('/projects/1/items-data')->json('html');
    expect($rows)
        ->toContain('Microscope Updated')
        ->toContain('&#8369;1,250.50')
        ->toContain('&#8369;900.00');
});

it('requires an item name and does not update a project item on invalid input', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $editUrl = route('projects.items.edit', [1, 1]);

    $this->from($editUrl)
        ->put(route('projects.items.update', [1, 1]), ['unit' => 'piece'])
        ->assertRedirect($editUrl)
        ->assertSessionHasErrors('item_name');

    $this->assertDatabaseHas('item', ['item_id' => 1, 'project_id' => 1, 'item_name' => 'Microscope']);
});

it('rejects invalid project item prices without changing the saved item', function (string $price) {
    projectDetailsUser();
    projectDetailsFixtures();

    $this->from(route('projects.items.edit', [1, 1]))
        ->put(route('projects.items.update', [1, 1]), ['item_name' => 'Microscope', 'price' => $price])
        ->assertSessionHasErrors('price');

    $this->assertDatabaseHas('item', [
        'item_id' => 1,
        'project_id' => 1,
        'item_name' => 'Microscope',
        'price' => null,
    ]);
})->with([
    'negative price' => '-1',
    'more than two decimal places' => '1.234',
]);

it('does not expose or update an item outside its project', function () {
    projectDetailsUser();
    projectDetailsFixtures();

    $this->get(route('projects.items.show', [1, 2]))->assertNotFound();
    $this->put(route('projects.items.update', [1, 2]), ['item_name' => 'Changed'])->assertNotFound();

    $this->assertDatabaseHas('item', ['item_id' => 2, 'project_id' => 2, 'item_name' => 'Other item']);
});

it('denies project item actions to users outside the Project Details roles', function () {
    projectDetailsUser('MMC', 'Executive');
    projectDetailsFixtures();

    $this->get(route('projects.items.show', [1, 1]))->assertForbidden();
    $this->get(route('projects.items.edit', [1, 1]))->assertForbidden();
    $this->put(route('projects.items.update', [1, 1]), ['item_name' => 'Changed'])->assertForbidden();

    $this->assertDatabaseHas('item', ['item_id' => 1, 'project_id' => 1, 'item_name' => 'Microscope']);
});

it('uses type filters when the schema contains type columns', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    Schema::table('item', fn (Blueprint $table) => $table->string('item_type')->nullable());
    Schema::table('package', fn (Blueprint $table) => $table->string('package_type')->nullable());
    DB::table('item')->where('item_id', 1)->update(['item_type' => 'Science']);
    DB::table('package')->where('package_id', 2)->update(['package_type' => 'Kit']);

    $this->getJson('/projects/1/detail-options?section=items')->assertExactJson(['options' => ['Science']]);
    $this->getJson('/projects/1/items-data?item_type=Science')->assertJsonPath('total', 1);
    $this->getJson('/projects/1/items-data?item_type=Other')->assertJsonPath('total', 0);
    $this->getJson('/projects/1/packages-data?package_type=Kit')->assertJsonPath('total', 1)->assertSee('Package 2');
});

it('paginates detail rows in SQL with a default of 25 and a maximum of 100', function (string $section) {
    projectDetailsUser();
    projectDetailsFixtures();
    for ($number = 10; $number < 130; $number++) {
        $record = match ($section) {
            'schools' => ['school_id' => (string) $number, 'project_id' => 1, 'school_name' => 'School '.$number],
            'items' => ['item_id' => $number, 'project_id' => 1, 'item_name' => 'Item '.$number],
            'packages' => ['package_id' => $number, 'lot_id' => 1, 'package_num' => $number],
        };
        DB::table(match ($section) {
            'schools' => 'school', 'items' => 'item', 'packages' => 'package'
        })->insert($record);
    }
    DB::enableQueryLog();

    $first = $this->getJson('/projects/1/'.$section.'-data');

    $first->assertOk()->assertJsonPath('per_page', 25)->assertJsonPath('from', 1)->assertJsonPath('to', 25);
    expect(substr_count($first->json('html'), 'class="'.rtrim($section, 's').'-row'))->toBe(25);
    expect(collect(DB::getQueryLog())->pluck('query')->contains(fn (string $sql): bool => str_contains($sql, 'limit 25 offset 0')))->toBeTrue();
    $this->getJson('/projects/1/'.$section.'-data?page=2')->assertJsonPath('from', 26)->assertJsonPath('to', 50);
    $this->getJson('/projects/1/'.$section.'-data?per_page=100')->assertJsonPath('to', 100);
    $this->getJson('/projects/1/'.$section.'-data?per_page=101')->assertUnprocessable()->assertJsonValidationErrors('per_page');
    $this->getJson('/projects/1/'.$section.'-data?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
})->with(['schools', 'items', 'packages']);

it('keeps large lot and keystage structures out of the initial HTML and bounds their endpoints', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    for ($number = 10; $number < 130; $number++) {
        DB::table('keystage')->insert(['keystage_id' => $number, 'lot_id' => 1, 'keystage_num' => $number, 'description' => 'Large structure detail']);
    }

    $this->get('/projects/1')->assertOk()->assertViewHas('structureIsSmall', false)->assertDontSee('Large structure detail');
    $this->getJson('/projects/1/lots-data')->assertJsonPath('total', 2)->assertSee('120 keystages');
    $this->getJson('/projects/1/keystages-data?lot=1&page=2')->assertJsonPath('total', 120)->assertJsonPath('from', 26)->assertJsonPath('to', 50);
    $this->getJson('/projects/1/detail-options?section=packages&level=keystage&lot=1')->assertJsonCount(100, 'options')->assertJsonPath('next_page', 2);
});

it('escapes school values and returns fresh rows and counts after data changes', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    DB::table('school')->insert(['school_id' => '004', 'project_id' => 1, 'school_name' => '<script>alert(1)</script>']);

    $response = $this->getJson('/projects/1/schools-data')->assertJsonPath('total', 3);
    expect($response->json('html'))->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')->not->toContain('<script>');
    DB::table('school')->where('school_id', '004')->update(['school_name' => 'Renamed']);
    $this->getJson('/projects/1/schools-data?search=Renamed')->assertJsonPath('total', 1)->assertJsonPath('total_count', 3);
    DB::table('school')->where('school_id', '004')->delete();
    $this->getJson('/projects/1/schools-data')->assertJsonPath('total', 2)->assertJsonPath('total_count', 2);
});

it('requires authentication and MMC project access on each detail endpoint', function (string $endpoint) {
    projectDetailsFixtures();
    $this->getJson('/projects/1/'.$endpoint)->assertUnauthorized();
    projectDetailsUser('MI');
    $this->getJson('/projects/1/'.$endpoint)->assertForbidden();
})->with(['schools-data', 'items-data', 'packages-data', 'lots-data', 'keystages-data', 'detail-options']);

it('rejects disallowed roles, missing projects and unsafe option identifiers', function () {
    projectDetailsFixtures();
    projectDetailsUser('MMC', 'Administrator');
    $this->getJson('/projects/1/schools-data')->assertForbidden();
    projectDetailsUser();

    $this->getJson('/projects/999/schools-data')->assertNotFound();
    $this->getJson('/projects/1/detail-options?section=schools&level=school_name')->assertUnprocessable()->assertJsonValidationErrors('level');
    $this->getJson('/projects/1/detail-options?section=deliveries&level=region')->assertUnprocessable()->assertJsonValidationErrors('section');
});

it('keeps the initial response bounded as detail counts grow', function () {
    projectDetailsUser();
    projectDetailsFixtures();
    $small = $this->get('/projects/1')->assertOk();
    for ($batch = 0; $batch < 20; $batch++) {
        $schools = $items = $packages = [];
        for ($offset = 0; $offset < 500; $offset++) {
            $number = 10 + $batch * 500 + $offset;
            $schools[] = ['school_id' => (string) $number, 'project_id' => 1, 'school_name' => 'Large school '.$number];
            $items[] = ['item_id' => $number, 'project_id' => 1, 'item_name' => 'Large item '.$number];
            $packages[] = ['package_id' => $number, 'lot_id' => 1, 'package_num' => $number];
        }
        DB::table('school')->insert($schools);
        DB::table('item')->insert($items);
        DB::table('package')->insert($packages);
    }
    unset($schools, $items, $packages);
    DB::flushQueryLog();
    DB::enableQueryLog();
    memory_reset_peak_usage();
    $start = hrtime(true);

    $response = $this->get('/projects/1');

    $elapsed = (hrtime(true) - $start) / 1_000_000;
    $peak = memory_get_peak_usage(true);
    $response->assertOk()->assertViewHas('schoolCount', 10002)->assertViewHas('itemCount', 10001)->assertViewHas('packageCount', 10002)
        ->assertDontSee('Large school')->assertDontSee('Large item');
    expect(strlen($response->getContent()))->toBeLessThan(strlen($small->getContent()) + 1000);
    expect(count(DB::getQueryLog()))->toBeLessThan(25);
    expect($peak)->toBeLessThan(128 * 1024 * 1024);
    fwrite(STDERR, PHP_EOL.'Synthetic project (10,000 added records per detail table): '.json_encode([
        'http_status' => $response->getStatusCode(), 'response_ms' => round($elapsed, 2),
        'peak_php_bytes' => $peak, 'html_bytes' => strlen($response->getContent()), 'queries' => count(DB::getQueryLog()),
    ]).PHP_EOL);
});

it('renders empty projects and empty filtered pages without changing their counts', function () {
    projectDetailsUser();
    DB::table('projects')->insert(['project_id' => 1, 'project_name' => 'Empty project']);

    $this->get('/projects/1')->assertOk()->assertViewHas('schoolCount', 0)->assertViewHas('itemCount', 0)->assertViewHas('packageCount', 0)->assertViewHas('structureIsSmall', true);
    $this->getJson('/projects/1/schools-data?page=5')->assertJsonPath('total', 0)->assertJsonPath('total_count', 0)->assertJsonPath('from', null)->assertSee('No schools found');
    $this->getJson('/projects/1/items-data')->assertJsonPath('total', 0)->assertSee('No items found');
    $this->getJson('/projects/1/packages-data')->assertJsonPath('total', 0)->assertSee('No packages found');
});

it('preserves projects that already have delivery records', function () {
    projectDetailsUser();
    projectDetailsFixtures();

    $this->delete(route('projects.destroy', 1))
        ->assertRedirect(route('projects.index'))
        ->assertSessionHas('error', 'This project has linked records and cannot be deleted.');

    $this->assertDatabaseHas('projects', ['project_id' => 1]);
});

/**
 * @return array{ref_no: string, project_name: string, agency: string, contract_amount: int, ABC: int, start_date: string, end_date: string, status: string}
 */
function projectAgencyPayload(): array
{
    return [
        'ref_no' => 'AGENCY-001',
        'contract_number' => 'PROJECT-001',
        'project_name' => 'Community equipment',
        'agency' => '__other__',
        'contract_amount' => 1000,
        'ABC' => 1200,
        'start_date' => '2026-10-01',
        'end_date' => '2026-11-01',
        'status' => 'Pending',
    ];
}

describe('project agencies', function () {
    it('requires a project number before creating a project', function () {
        projectDetailsUser();

        $response = $this->from(route('projects.index'))->post(route('projects.store'), [
            ...projectAgencyPayload(),
            'contract_number' => '',
        ]);

        $response->assertRedirect(route('projects.index'))->assertSessionHasErrors('contract_number');
        $this->assertDatabaseCount('projects', 0);
    });

    it('saves the trimmed custom agency name when Others is selected', function () {
        projectDetailsUser();
        $payload = [...projectAgencyPayload(), 'other_agency' => '  City Housing Office  '];

        $response = $this->from(route('projects.index'))->post(route('projects.store'), $payload);

        $response->assertRedirect(route('projects.index'))->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Project added successfully.');
        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseHas('projects', ['ref_no' => 'AGENCY-001', 'agency' => 'City Housing Office']);
    });

    it('rejects invalid agency input without creating a project', function (array $input, string $field, string $message) {
        projectDetailsUser();

        $response = $this->from(route('projects.index'))->post(route('projects.store'), [...projectAgencyPayload(), ...$input]);

        $response->assertRedirect(route('projects.index'))->assertSessionHasErrors([$field => $message]);
        $this->assertDatabaseCount('projects', 0);
    })->with([
        'missing custom name' => [[], 'other_agency', 'Please enter an agency name.'],
        'whitespace custom name' => [['other_agency' => '   '], 'other_agency', 'Please enter an agency name.'],
        'custom name too long' => [['other_agency' => str_repeat('A', 256)], 'other_agency', 'The other agency field must not be greater than 255 characters.'],
        'custom name is an array' => [['other_agency' => ['City Housing Office']], 'other_agency', 'The other agency field must be a string.'],
        'selected name too long' => [['agency' => str_repeat('A', 256)], 'agency', 'The agency field must not be greater than 255 characters.'],
    ]);

    it('reuses the selected agency and ignores an unused custom name', function (string $agency) {
        projectDetailsUser();
        DB::table('projects')->insert(['project_name' => 'Existing project', 'agency' => $agency]);
        $payload = [...projectAgencyPayload(), 'agency' => $agency, 'other_agency' => ['Unused input']];

        $response = $this->from(route('projects.index'))->post(route('projects.store'), $payload);

        $response->assertRedirect(route('projects.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('projects', 2);
        $this->assertDatabaseHas('projects', ['ref_no' => 'AGENCY-001', 'agency' => $agency]);
    })->with(['Deped', 'Dpwh', 'City Housing Office']);

    it('restores the custom agency and entered project fields after validation fails', function () {
        projectDetailsUser();
        DB::connection()->getPdo()->sqliteCreateFunction('YEAR', static fn (?string $date): ?int => $date === null ? null : (int) substr($date, 0, 4), 1);
        $payload = [
            ...projectAgencyPayload(),
            'other_agency' => 'Housing "Office"',
            'contract_number' => 'CONTRACT-42',
            'notice_of_award_date' => '2026-09-23',
            'end_date' => '2026-09-01',
        ];

        $rejected = $this->from(route('projects.index'))->post(route('projects.store'), $payload);

        $rejected->assertRedirect(route('projects.index'))->assertSessionHasErrors('end_date')
            ->assertSessionHasInput('agency', '__other__')
            ->assertSessionHasInput('contract_amount', 1000)
            ->assertSessionHasInput('ABC', 1200)
            ->assertSessionHasInput('notice_of_award_date', '2026-09-23');
        $this->assertDatabaseCount('projects', 0);
        $response = $this->get(route('projects.index'));
        $response->assertSee('The end date field must be a date after or equal to start date.');
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        foreach (['ref_no', 'project_name', 'contract_number', 'other_agency', 'notice_of_award_date', 'start_date', 'end_date'] as $field) {
            expect($xpath->evaluate('string(//form[@id="addProjectForm"]//input[@name="'.$field.'"]/@value)'))->toBe($payload[$field]);
        }
        expect($xpath->evaluate('string(//form[@id="addProjectForm"]//label[@for="project_notice_of_award_date"])'))->toContain('Date awarded');
        expect($xpath->evaluate('string(//form[@id="addProjectForm"]//input[@name="notice_of_award_date"]/@type)'))->toBe('date');
        expect($xpath->query('//form[@id="addProjectForm"]//input[@name="notice_of_award_date"]/@required'))->toHaveCount(0);
        expect($xpath->evaluate('string(//form[@id="addProjectForm"]//*[@role="alert"])'))
            ->toContain('The end date field must be a date after or equal to start date.');
    });

    it('offers saved agencies once and escapes custom names in the agency dropdown', function () {
        projectDetailsUser();
        DB::connection()->getPdo()->sqliteCreateFunction('YEAR', static fn (?string $date): ?int => $date === null ? null : (int) substr($date, 0, 4), 1);
        $customAgency = 'Housing "Office" <script>alert(1)</script>';
        foreach (['Deped', $customAgency, $customAgency, '', null] as $index => $agency) {
            DB::table('projects')->insert([
                ...projectAgencyPayload(),
                'ref_no' => 'EXISTING-'.$index,
                'agency' => $agency,
                'created_at' => '2026-10-01 00:00:00',
            ]);
        }

        $response = $this->get(route('projects.index'));

        $response->assertSee($customAgency)->assertDontSee($customAgency, false);
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $options = [];
        foreach ($xpath->query('//select[@id="project_agency"]/option') as $option) {
            $options[] = $option->getAttribute('value');
        }
        expect($options)->toHaveCount(5)->toContain('', 'Deped', 'Dpwh', $customAgency, '__other__');
        expect($xpath->evaluate('string(//select[@id="project_agency"]/option[@value="__other__"])'))->toBe('Others');
    });
});

describe('project award dates', function () {
    it('creates a project with an optional award date', function (array $awardInput, ?string $expectedDate) {
        projectDetailsUser();
        $payload = [...projectAgencyPayload(), 'agency' => 'Deped', ...$awardInput];

        $response = $this->from(route('projects.index'))->post(route('projects.store'), $payload);

        $response->assertRedirect(route('projects.index'))->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Project added successfully.');
        $this->assertDatabaseCount('projects', 1);
        $project = Project::query()->where('ref_no', 'AGENCY-001')->firstOrFail();
        expect($project->notice_of_award_date?->toDateString())->toBe($expectedDate);
    })->with([
        'provided date' => [['notice_of_award_date' => '2026-09-23'], '2026-09-23'],
        'omitted date' => [[], null],
        'blank date' => [['notice_of_award_date' => ''], null],
    ]);

    it('rejects invalid award dates without creating a project', function (string $awardDate) {
        projectDetailsUser();
        $payload = [...projectAgencyPayload(), 'agency' => 'Deped', 'notice_of_award_date' => $awardDate];

        $response = $this->from(route('projects.index'))->post(route('projects.store'), $payload);

        $response->assertRedirect(route('projects.index'))->assertSessionHasErrors([
            'notice_of_award_date' => 'The notice of award date field must match the format Y-m-d.',
        ]);
        $this->assertDatabaseCount('projects', 0);
    })->with([
        'impossible calendar date' => '2026-02-30',
        'wrong date format' => '23/09/2026',
    ]);
});

describe('project DR progress report', function () {
    it('scopes DRs by creation date and excludes delivery progress after the cutoff', function () {
        $this->travelTo(CarbonImmutable::parse('2026-11-05 12:00:00', config('app.timezone')));
        $today = CarbonImmutable::today(config('app.timezone'));
        $cutoff = $today->subDays(4);
        $start = $today->subDays(10);
        DB::table('projects')->insert(['project_id' => 91, 'project_name' => 'DR report', 'start_date' => $start->toDateString()]);
        DB::table('deliveries')->insert([
            ['delivery_id' => 901, 'project_id' => 91, 'dr_no' => 'DR-A', 'lot_id' => 990, 'status' => 'pending', 'created_at' => $start->toDateTimeString(), 'delivered_date' => $start->addDays(2)->toDateString()],
            ['delivery_id' => 902, 'project_id' => 91, 'dr_no' => 'DR-B', 'lot_id' => 990, 'status' => 'pending', 'created_at' => $cutoff->subDay()->toDateTimeString(), 'delivered_date' => $cutoff->addDay()->toDateString()],
            ['delivery_id' => 903, 'project_id' => 91, 'dr_no' => 'DR-C', 'lot_id' => 990, 'status' => 'pending', 'created_at' => $cutoff->addDay()->toDateTimeString(), 'delivered_date' => null],
        ]);

        $report = app(ProjectDrProgressReportService::class)->summarize(91, $cutoff);

        expect($report['total_drs'])->toBe(2)
            ->and($report['completed'])->toBe(1)
            ->and($report['remaining'])->toBe(1)
            ->and($report['percentage'])->toBe(50.0)
            ->and($report['days_remaining'])->toBe(0)
            ->and($report['pace_status'])->toBe('Cutoff passed');
    });

    it('does not treat DR creation as progress and reports undated completed states', function () {
        $this->travelTo(CarbonImmutable::parse('2026-11-05 12:00:00', config('app.timezone')));
        $today = CarbonImmutable::today(config('app.timezone'));
        DB::table('projects')->insert(['project_id' => 92, 'project_name' => 'Undated DR report', 'start_date' => $today->subDays(2)->toDateString()]);
        DB::table('deliveries')->insert([
            ['delivery_id' => 911, 'project_id' => 92, 'dr_no' => 'DR-PENDING', 'lot_id' => 991, 'status' => 'pending', 'created_at' => $today->subDays(2)->toDateTimeString()],
            ['delivery_id' => 912, 'project_id' => 92, 'dr_no' => 'DR-UNDATED', 'lot_id' => 991, 'status' => 'delivered', 'created_at' => $today->subDay()->toDateTimeString()],
        ]);

        $report = app(ProjectDrProgressReportService::class)->summarize(92, $today);

        expect($report['total_drs'])->toBe(2)
            ->and($report['completed'])->toBe(0)
            ->and($report['remaining'])->toBe(2)
            ->and($report['data_limitation'])->toContain('1 DR(s)');
    });

    it('calculates future target pace without negative days', function () {
        $this->travelTo(CarbonImmutable::parse('2026-11-05 12:00:00', config('app.timezone')));
        $today = CarbonImmutable::today(config('app.timezone'));
        $cutoff = $today->addDays(7);
        DB::table('projects')->insert(['project_id' => 93, 'project_name' => 'Future DR report', 'start_date' => $today->subDays(3)->toDateString()]);
        DB::table('deliveries')->insert([
            ['delivery_id' => 921, 'project_id' => 93, 'dr_no' => 'DR-DONE', 'lot_id' => 992, 'status' => 'pending', 'created_at' => $today->subDay()->toDateTimeString(), 'delivered_date' => $today->toDateString()],
            ['delivery_id' => 922, 'project_id' => 93, 'dr_no' => 'DR-OPEN', 'lot_id' => 992, 'status' => 'pending', 'created_at' => $today->toDateTimeString(), 'delivered_date' => null],
        ]);

        $report = app(ProjectDrProgressReportService::class)->summarize(93, $cutoff);

        expect($report['days_remaining'])->toBe(7)
            ->and($report['required_per_day'])->toBe(0.14)
            ->and($report['recent_pace'])->toBe(0.14)
            ->and($report['pace_status'])->toBe('On track')
            ->and($report['pace_assessment'])->toBe('ON TRACK TO MEET NOV 12')
            ->and($report['elapsed_percentage'])->toBe(30.0)
            ->and($report['recorded_through_today'])->toBe(2);
    });

    it('forecasts a wide miss when no DRs completed in the recent seven-day period', function () {
        $this->travelTo(CarbonImmutable::parse('2026-11-05 12:00:00', config('app.timezone')));
        $today = CarbonImmutable::today(config('app.timezone'));
        $cutoff = CarbonImmutable::parse('2026-12-15', config('app.timezone'));
        DB::table('projects')->insert(['project_id' => 96, 'project_name' => 'No recent completions', 'start_date' => $today->subDays(20)->toDateString()]);
        DB::table('deliveries')->insert([
            ['delivery_id' => 961, 'project_id' => 96, 'dr_no' => 'DR-NO-RECENT-1', 'lot_id' => 996, 'status' => 'pending', 'created_at' => $today->subDays(19)->toDateTimeString(), 'delivered_date' => null],
            ['delivery_id' => 962, 'project_id' => 96, 'dr_no' => 'DR-NO-RECENT-2', 'lot_id' => 996, 'status' => 'pending', 'created_at' => $today->subDays(18)->toDateTimeString(), 'delivered_date' => null],
        ]);

        $report = app(ProjectDrProgressReportService::class)->summarize(96, $cutoff);

        expect($report['days_remaining'])->toBe(40)
            ->and($report['recent_pace'])->toBe(0.0)
            ->and($report['required_per_day'])->toBe(0.05)
            ->and($report['pace_assessment'])->toBe('WILL MISS DEC 15 BY A WIDE MARGIN')
            ->and($report['elapsed_percentage'])->toBeLessThan(100);
    });

    it('uses dated package delivery history to determine completion at the cutoff', function () {
        $this->travelTo(CarbonImmutable::parse('2026-11-05 12:00:00', config('app.timezone')));
        $today = CarbonImmutable::today(config('app.timezone'));
        $cutoff = $today->subDays(2);
        DB::table('projects')->insert(['project_id' => 94, 'project_name' => 'Package history report', 'start_date' => $today->subDays(5)->toDateString()]);
        DB::table('deliveries')->insert([
            ['delivery_id' => 941, 'project_id' => 94, 'dr_no' => 'DR-BEFORE', 'lot_id' => 994, 'status' => 'pending', 'created_at' => $today->subDays(5)->toDateTimeString()],
            ['delivery_id' => 942, 'project_id' => 94, 'dr_no' => 'DR-AFTER', 'lot_id' => 995, 'status' => 'pending', 'created_at' => $today->subDays(5)->toDateTimeString()],
        ]);
        DB::table('package')->insert([
            ['package_id' => 9941, 'lot_id' => 994],
            ['package_id' => 9942, 'lot_id' => 995],
        ]);
        DB::table('package_status')->insert([
            ['package_status_id' => 9941, 'delivery_id' => 941, 'package_id' => 9941, 'status' => 'delivered'],
            ['package_status_id' => 9942, 'delivery_id' => 942, 'package_id' => 9942, 'status' => 'delivered'],
        ]);
        DB::table('delivery_history')->insert([
            ['id' => 9941, 'package_status_id' => 9941, 'status' => 'delivered', 'created_at' => $today->subDays(3)->toDateTimeString()],
            ['id' => 9942, 'package_status_id' => 9942, 'status' => 'delivered', 'created_at' => $today->subDay()->toDateTimeString()],
        ]);

        $report = app(ProjectDrProgressReportService::class)->summarize(94, $cutoff);

        expect($report['total_drs'])->toBe(2)
            ->and($report['completed'])->toBe(1)
            ->and($report['remaining'])->toBe(1);
    });

    it('renders the cutoff filter and DR report for the selected project', function () {
        $this->travelTo(CarbonImmutable::parse('2026-11-05 12:00:00', config('app.timezone')));
        projectDetailsUser();
        $cutoff = CarbonImmutable::today(config('app.timezone'))->subDay();
        DB::table('projects')->insert(['project_id' => 95, 'project_name' => 'Visible report', 'start_date' => $cutoff->subDays(3)->toDateString()]);
        $billingStatus = Mockery::mock(BillingDocumentStatusService::class);
        $billingStatus->shouldReceive('summarize')->twice()->with(95)->andReturn([
            'total' => 0, 'processed' => 0, 'remaining' => 0, 'processed_today' => 0, 'source_error' => null,
        ]);
        $this->app->instance(BillingDocumentStatusService::class, $billingStatus);

        $response = $this->get(route('projects.reports.analytics', ['project_id' => 95, 'cutoff_date' => $cutoff->toDateString()]));

        $response->assertOk()
            ->assertSee('Cutoff Date')
            ->assertSee('How this report is counted')
            ->assertSee('Time elapsed')
            ->assertSee('DRs recorded through today')
            ->assertSee($cutoff->toDateString())
            ->assertSee('aria-label="Cutoff timeline', false);

        $this->getJson(route('projects.reports.analytics.data', ['project_id' => 95, 'cutoff_date' => $cutoff->toDateString()]))
            ->assertOk()
            ->assertJsonPath('dr_progress.cutoff_date', $cutoff->toDateString());
    });

    it('rejects cutoff dates that do not use the date picker format', function () {
        projectDetailsUser();

        $this->from(route('projects.reports.analytics'))
            ->get(route('projects.reports.analytics', ['cutoff_date' => 'not-a-date']))
            ->assertRedirect(route('projects.reports.analytics'))
            ->assertSessionHasErrors('cutoff_date');
    });

    it('counts unique schools from completed receipts and partner delivery statuses', function () {
        $user = projectDetailsUser();
        $projectId = 502698;
        DB::table('projects')->insert(['project_id' => $projectId, 'project_name' => 'SME2']);
        (require database_path('migrations/2026_10_13_082243_create_logistics_channel_management_tables.php'))->up();
        (require database_path('migrations/2026_11_06_065116_create_logistics_integration_regions_table.php'))->up();
        (require database_path('migrations/2026_11_26_064055_create_mmc_platform_masterlist_records_table.php'))->up();

        $integrationId = DB::table('logistics_integrations')->insertGetId([
            'integration_id' => 'airspeed-test',
            'name' => 'Airspeed',
            'authentication_method' => 'manual',
            'enabled_event_types' => '[]',
            'status' => 'active',
        ]);
        DB::table('logistics_integration_projects')->insert([
            'integration_id' => $integrationId,
            'project_id' => $projectId,
        ]);
        DB::table('logistics_integration_regions')->insert([
            'integration_id' => $integrationId,
            'project_id' => $projectId,
            'region' => 'Region V',
        ]);
        DB::table('mmc_platform_masterlist_records')->insert([
            [
                'company_id' => $user->companies()->sole()->getKey(),
                'tracker_project_id' => $projectId,
                'source_program_id' => 'program-test',
                'delivery_id' => 'masterlist-1',
                'school_id' => 'SCHOOL-1',
                'region' => 'Region V',
                'status' => 'Compliant',
                'returned_to_office_at' => null,
            ],
            [
                'company_id' => $user->companies()->sole()->getKey(),
                'tracker_project_id' => $projectId,
                'source_program_id' => 'program-test',
                'delivery_id' => 'masterlist-2',
                'school_id' => 'SCHOOL-2',
                'region' => 'Region V',
                'status' => 'Non-compliant',
                'returned_to_office_at' => '2026-11-20',
            ],
            [
                'company_id' => $user->companies()->sole()->getKey(),
                'tracker_project_id' => $projectId,
                'source_program_id' => 'program-test',
                'delivery_id' => 'masterlist-3',
                'school_id' => 'SCHOOL-3',
                'region' => 'Region VI',
                'status' => 'Compliant',
                'returned_to_office_at' => null,
            ],
        ]);
        DB::table('deliveries')->insert([
            ['project_id' => $projectId, 'school_id' => 'SCHOOL-1', 'dr_no' => 'DR-1', 'status' => 'delivered'],
            ['project_id' => $projectId, 'school_id' => 'SCHOOL-2', 'dr_no' => 'DR-2', 'status' => 'pending'],
            ['project_id' => $projectId, 'school_id' => 'SCHOOL-3', 'dr_no' => 'DR-3', 'status' => 'delivered'],
        ]);

        $billingStatus = Mockery::mock(BillingDocumentStatusService::class);
        $billingStatus->shouldReceive('summarize')->twice()->with($projectId)->andReturn([
            'total' => 0, 'processed' => 0, 'remaining' => 0, 'processed_today' => 0, 'source_error' => null,
        ]);
        $billingStatus->shouldReceive('summarizeByLot')->twice()->with($projectId)->andReturn([]);
        $this->app->instance(BillingDocumentStatusService::class, $billingStatus);
        $drProgressReport = Mockery::mock(ProjectDrProgressReportService::class);
        $drProgressReport->shouldReceive('summarize')->twice()->andReturn([]);
        $this->app->instance(ProjectDrProgressReportService::class, $drProgressReport);

        $this->get(route('projects.reports.analytics', ['project_id' => $projectId]))
            ->assertSee('Schools Delivered by Logistics')
            ->assertSee('Not yet delivered')
            ->assertDontSee('Pouches Returned by Logistics')
            ->assertViewHas('logisticsDeliverySummaries', fn (array $summaries): bool => count($summaries) === 1
                && $summaries[0]['total'] === 2
                && $summaries[0]['delivered'] === 1
                && $summaries[0]['remaining'] === 1
                && $summaries[0]['compliant'] === 1
                && $summaries[0]['non_compliant'] === 0);

        (require database_path('migrations/2026_10_13_062831_create_logistics_webhook_events_table.php'))->up();
        (require database_path('migrations/2026_10_13_070536_create_logistics_dr_tracking_table.php'))->up();
        foreach (['DR-1' => 'SCHOOL-1', 'DR-2' => ' school-2 ', 'DR-3' => 'SCHOOL-3', 'DR-4' => 'SCHOOL-2'] as $dr => $schoolId) {
            $eventId = DB::table('logistics_webhook_events')->insertGetId([
                'integration_id' => 'airspeed-test',
                'external_event_id' => $dr,
                'event_type' => 'delivery.delivered',
                'dr_reference' => $dr,
                'external_allocation_reference' => $schoolId,
                'payload' => '{}',
                'payload_hash' => hash('sha256', '{}'),
                'event_occurred_at' => now(),
            ]);
            DB::table('logistics_dr_tracking')->insert([
                'integration_id' => 'airspeed-test',
                'project_id' => $projectId,
                'school_id' => $schoolId,
                'dr_reference' => $dr,
                'school_scope_hash' => hash('sha256', $schoolId),
                'dr_reference_hash' => hash('sha256', $dr),
                'logistics_status' => 'delivered',
                'latest_event_id' => $dr,
                'latest_webhook_event_row_id' => $eventId,
                'event_occurred_at' => now(),
                'latest_sequence' => 1,
                'last_synchronized_at' => now(),
            ]);
        }

        $this->get(route('projects.reports.analytics', ['project_id' => $projectId]))
            ->assertViewHas('logisticsDeliverySummaries', fn (array $summaries): bool => count($summaries) === 1
                && $summaries[0]['total'] === 2
                && $summaries[0]['delivered'] === 2
                && $summaries[0]['remaining'] === 0
                && $summaries[0]['compliant'] === 1
                && $summaries[0]['non_compliant'] === 1);
    });

    it('shows only the linked MMC snapshot for the active company in reports and analytics', function () {
        $user = projectDetailsUser();
        $companyId = $user->companies()->sole()->getKey();
        $otherCompany = Company::create(['code' => 'OTHER', 'name' => 'Other company', 'is_active' => true]);
        $programId = config('services.mmc_platform.report_programs.502698');
        DB::table('projects')->insert([
            ['project_id' => 502698, 'project_name' => 'SME2'],
            ['project_id' => 95, 'project_name' => 'Unlinked project'],
            ['project_id' => 96, 'project_name' => 'Unassigned MMC project'],
        ]);
        (require database_path('migrations/2026_11_11_095147_create_mmc_platform_project_syncs_table.php'))->up();
        (require database_path('migrations/2026_11_26_062033_add_tracker_project_id_to_mmc_platform_project_syncs_table.php'))->up();
        $billingStatus = Mockery::mock(BillingDocumentStatusService::class);
        $billingStatus->shouldReceive('summarize')->andReturn([
            'total' => 0, 'processed' => 0, 'remaining' => 0, 'processed_today' => 0, 'source_error' => null,
        ]);
        $this->app->instance(BillingDocumentStatusService::class, $billingStatus);

        $reportUrl = route('projects.reports.analytics', ['project_id' => 502698]);
        $snapshot = [
            'company_id' => $companyId,
            'program_id' => $programId,
            'tracker_project_id' => 502698,
            'records' => '{}',
            'record_count' => 1234,
            'entity_counts' => '{"schools":432,"lots":3}',
            'synced_at' => '2026-11-26 12:00:00',
        ];
        DB::table('mmc_platform_project_syncs')->insert([
            ...$snapshot, 'company_id' => $otherCompany->getKey(),
        ]);
        DB::table('mmc_platform_project_syncs')->insert([
            ...$snapshot, 'program_id' => 'unlinked-program', 'tracker_project_id' => 96,
        ]);
        $this->get($reportUrl)->assertOk()->assertDontSee('MMC Platform Master List');

        DB::table('mmc_platform_project_syncs')->insert($snapshot);

        $this->get($reportUrl)
            ->assertOk()
            ->assertSee('MMC Platform Master List')
            ->assertSee('Last synced')
            ->assertSee('1,234');
        $this->getJson(route('projects.reports.analytics.data', ['project_id' => 502698]))
            ->assertOk()
            ->assertJsonPath('mmc_platform_sync.record_count', 1234)
            ->assertJsonPath('mmc_platform_sync.entity_counts.schools', 432);
        $this->get(route('projects.reports.analytics', ['project_id' => 95]))
            ->assertOk()
            ->assertDontSee('MMC Platform Master List');
    });
});
