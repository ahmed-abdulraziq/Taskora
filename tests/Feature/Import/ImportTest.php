<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Collaboration\Notifications\TaskAssigned;
use App\Domain\Collaboration\Notifications\TasksAssigned;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Import\Support\CellText;
use App\Domain\Import\Support\SheetReader;
use App\Domain\Import\Support\SheetWriter;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Support\SessionKey;

require_once __DIR__.'/../Erp/ErpHelpers.php';

function sheet(string $contents, string $name = 'list.csv'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $contents);
}

function importRoute(string $action, Company $company, string $target, ?Project $project = null): string
{
    return route('imports.'.$action, array_filter(['company' => $company, 'target' => $target, 'project' => $project]));
}

/**
 * The checked file, as the dialog gets it.
 *
 * @return array{columns: list<array<string, string>>, ignored: list<string>, rows: list<array<string, mixed>>}
 */
function checkSheet(User $user, Company $company, string $target, UploadedFile $file, ?Project $project = null): array
{
    test()->actingAs($user)->post(importRoute('preview', $company, $target, $project), ['file' => $file])->assertSessionHasNoErrors()->assertRedirect();

    return session(SessionKey::FLASH_DATA)['sheetPreview'];
}

/**
 * @param  list<array<string, string>>  $rows
 */
function addRows(User $user, Company $company, string $target, array $rows, ?Project $project = null): string
{
    test()->actingAs($user)->post(importRoute('store', $company, $target, $project), ['rows' => $rows])->assertSessionHasNoErrors();

    return session(SessionKey::FLASH_DATA)['toast']['message'];
}

/**
 * An Excel file made of the given parts, the way Excel lays one out.
 *
 * @param  array<string, string>  $parts
 */
function workbook(array $parts): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);

    foreach ($parts as $name => $contents) {
        $zip->addFromString($name, $contents);
    }

    $zip->close();
    $bytes = (string) file_get_contents($path);
    unlink($path);

    return $bytes;
}

it('imports clients from an Excel file with Arabic columns', function () {
    [$owner, $company] = memberOf();
    inCompany($company, fn () => Client::query()->create(['company_id' => $company->id, 'name' => 'Acme']));
    $file = sheet(app(SheetWriter::class)->write([
        ['قائمة العملاء'],
        ['اسم العميل', 'البريد الإلكتروني', 'الجوال', 'مسؤول التواصل'],
        ['شركة النور', 'info@noor.test', '0500', 'سارة'],
        ['ACME', '', '', ''],
        ['شركة النور', '', '', ''],
        ['عيادة', 'not-an-email', '', ''],
        ['', 'nameless@noor.test', '', ''],
    ], true), 'clients.xlsx');

    $checked = checkSheet($owner, $company, 'clients', $file);

    expect($checked['ignored'])->toBe(['الجوال'])
        ->and(array_column($checked['columns'], 'key'))->toBe(['name', 'contact_email', 'contact_name'])
        ->and(array_column($checked['rows'], 'line'))->toBe([3, 4, 5, 6, 7])
        ->and($checked['rows'][0]['values'])->toBe(['name' => 'شركة النور', 'contact_email' => 'info@noor.test', 'contact_name' => 'سارة'])
        ->and($checked['rows'][0]['error'])->toBeNull()
        ->and($checked['rows'][1]['error'])->toBe('There is already a client with this name.')
        ->and($checked['rows'][2]['error'])->toBe('This name is in the file twice.')
        ->and($checked['rows'][3]['error'])->toContain('Contact email')
        ->and($checked['rows'][4]['error'])->toContain('Name');

    // The rows are checked again, whatever is sent back.
    expect(addRows($owner, $company, 'clients', array_column($checked['rows'], 'values')))->toBe('1 added; 4 skipped.');

    $client = Client::withoutGlobalScopes()->where('name', 'شركة النور')->sole();
    expect($client)->company_id->toBe($company->id)->contact_email->toBe('info@noor.test')->contact_name->toBe('سارة')
        ->and(AuditLog::query()->withoutGlobalScopes()->where('action', 'import.clients')->sole()->data)->toBe(['count' => 1]);
});

it('gives a template that can be imported as it is', function (string $locale) {
    [$owner, $company] = erpCompany(['uses_stock' => true]);
    $owner->forceFill(['locale' => $locale])->save();
    $project = makeProject($company, $owner);

    foreach (['clients' => null, 'items' => null, 'tasks' => $project] as $target => $of) {
        $response = $this->actingAs($owner)->get(importRoute('template', $company, $target, $of))->assertOk()->assertDownload("taskora-{$target}.xlsx");
        $checked = checkSheet($owner, $company, $target, sheet((string) $response->getContent(), 'template.xlsx'), $of);

        expect($checked['ignored'])->toBe([])
            ->and($checked['rows'])->toHaveCount(2)
            ->and(array_column($checked['rows'], 'error'))->toBe([null, null]);
    }
})->with(['ar', 'en']);

it('imports catalogue items, and starts the stock of products', function () {
    [$owner, $company] = erpCompany(['uses_stock' => true]);
    $csv = "\xEF\xBB\xBFالصنف;النوع;الكود;السعر;الضريبة;الكمية;التكلفة\n"
        ."شاشة;منتج;SCR-1;١٬٢٠٠٫٥٠;15%;10;900\n"
        ."استشارة;خدمة;;250;;;\n"
        ."لوحة;;KEY-1;\"1,100\";;5;\n"
        ."كابل;منتج;scr-1;10;;;\n"
        ."تدريب;خدمة;;300;;4;20\n"
        ."فأرة;جهاز;;30;;;\n"
        ."سماعة;منتج;;غالية;;;\n";

    $checked = checkSheet($owner, $company, 'items', sheet($csv));

    expect($checked['rows'][0]['values'])->toMatchArray(['kind' => 'منتج', 'price' => '1200.50', 'tax_rate' => '15'])
        ->and($checked['rows'][2]['values'])->toMatchArray(['kind' => '', 'price' => '1100'])
        ->and(array_column($checked['rows'], 'error'))->sequence(
            fn ($e) => $e->toBeNull(),
            fn ($e) => $e->toBeNull(),
            fn ($e) => $e->toBe('Write what one cost, for its quantity to have a value.'),
            fn ($e) => $e->toBe('This code is in the file twice.'),
            fn ($e) => $e->toBe('Only a product has a quantity.'),
            fn ($e) => $e->toBe('The type is Service or Product.'),
            fn ($e) => $e->toContain('Price before tax'),
        );

    addRows($owner, $company, 'items', array_column($checked['rows'], 'values'));

    $items = CatalogItem::withoutGlobalScopes()->orderBy('id')->get();
    expect($items->pluck('name')->all())->toBe(['شاشة', 'استشارة'])
        ->and($items[0])->on_hand->toBe('10.0000')->price->toBe('1200.50')->tracks_stock->toBeTrue()
        ->and($items[1])->kind->value->toBe('service');

    // The same file again adds nothing.
    expect(checkSheet($owner, $company, 'items', sheet($csv))['rows'][0]['error'])->toBe('There is already an item with this name.');
});

it('imports a project’s tasks, and tells each person once', function () {
    Notification::fake();
    [$owner, $company] = memberOf();
    $project = makeProject($company, $owner);
    $sara = joinCompany(User::factory()->create(['name' => 'Sara Saleh']), $company);
    $omar = joinCompany(User::factory()->create(['name' => 'Omar']), $company);
    joinCompany(User::factory()->create(['name' => 'Twin']), $company);
    joinCompany(User::factory()->create(['name' => 'Twin']), $company);
    $outsider = User::factory()->create();
    $label = inCompany($company, fn () => $project->labels()->create(['company_id' => $company->id, 'name' => 'Launch', 'color' => '#ff0000']));
    makeTask($project, $owner, ['title' => 'Old one']);

    $csv = "Task name,List,Assigned to,Priority,Due date,Estimate,Tags\n"
        ."Design,Doing,\"{$sara->email}, omar\",High,05/03/2027,1.5,launch\n"
        ."Write,,Sara Saleh,عاجلة,2027-03-09,,\n"
        ."old one,,,,,,\n"
        ."A,Nowhere,,,,,\n"
        ."B,,{$outsider->email},,,,\n"
        ."C,,Twin,,,,\n"
        ."D,,,Someday,,,\n"
        ."E,,,,31/02/2027,,\n"
        ."F,,,,,,Nope\n";
    $checked = checkSheet($owner, $company, 'tasks', sheet($csv), $project);

    expect(array_column($checked['rows'], 'error'))->sequence(
        fn ($e) => $e->toBeNull(),
        fn ($e) => $e->toBeNull(),
        fn ($e) => $e->toBe('The project already has a task with this title.'),
        fn ($e) => $e->toBe('The project has no status with this name.'),
        fn ($e) => $e->toContain('isn’t an active member'),
        fn ($e) => $e->toBe('Two members have this name. Use the email.'),
        fn ($e) => $e->toBe('The priority is Low, Medium, High or Urgent.'),
        fn ($e) => $e->toContain('Due date'),
        fn ($e) => $e->toBe('The project has no label with this name.'),
    );

    addRows($owner, $company, 'tasks', array_column($checked['rows'], 'values'), $project);

    [$old, $design, $write] = Task::withoutGlobalScopes()->with(['status', 'assignees', 'labels'])->orderBy('number')->get()->all();
    expect($design)->title->toBe('Design')->priority->value->toBe('high')->estimate_minutes->toBe(90)
        ->and($design->due_on->toDateString())->toBe('2027-03-05')
        ->and($design->status->category->value)->toBe('in_progress')
        ->and($design->assignees->modelKeys())->toEqualCanonicalizing([$sara->id, $omar->id])
        ->and($design->labels->modelKeys())->toBe([$label->id])
        ->and($write)->number->toBe(3)->priority->value->toBe('urgent')
        ->and(Task::withoutGlobalScopes()->count())->toBe(3);

    Notification::assertSentToTimes($sara, TasksAssigned::class, 1);
    Notification::assertNotSentTo($sara, TaskAssigned::class);
    Notification::assertSentToTimes($omar, TaskAssigned::class, 1);
});

it('keeps imports to the people who may add each thing', function () {
    [$owner, $company] = memberOf();
    $member = memberOf($company, CompanyRole::Member)[0];
    $project = makeProject($company, $owner);
    $viewer = addToProject($project, memberOf($company, CompanyRole::Member)[0], ProjectRole::Viewer);
    [$stranger, $elsewhere] = memberOf();
    $rows = ['rows' => [['name' => 'X', 'title' => 'X', 'price' => '1']]];

    $this->actingAs($member)->post(importRoute('store', $company, 'clients'), $rows)->assertForbidden();
    $this->actingAs($member)->get(importRoute('template', $company, 'clients'))->assertForbidden();
    $this->actingAs($viewer)->post(importRoute('store', $company, 'tasks', $project), $rows)->assertForbidden();
    // The ERP is off, a project's tasks need a project, and clients have none.
    $this->actingAs($owner)->post(importRoute('store', $company, 'items'), $rows)->assertNotFound();
    $this->actingAs($owner)->post(importRoute('store', $company, 'tasks'), $rows)->assertNotFound();
    $this->actingAs($owner)->post(importRoute('store', $company, 'clients', $project), $rows)->assertNotFound();
    // Another company's people, and its projects.
    $this->actingAs($stranger)->post(importRoute('store', $company, 'clients'), $rows)->assertNotFound();
    $this->actingAs($stranger)->post(importRoute('store', $elsewhere, 'tasks', $project), $rows)->assertNotFound();

    expect(Client::withoutGlobalScopes()->count())->toBe(0)->and(Task::withoutGlobalScopes()->count())->toBe(0);
});

it('reads files the way Excel saves them', function () {
    $main = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
    $bytes = workbook([
        'xl/workbook.xml' => "<workbook {$main} xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"><sheets><sheet name=\"A\" sheetId=\"1\" r:id=\"rId7\"/></sheets></workbook>",
        'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId7" Target="worksheets/first.xml"/></Relationships>',
        'xl/sharedStrings.xml' => "<sst {$main}><si><t>Name</t></si><si><r><t>Rich </t></r><r><t>text</t></r><rPh><t>no</t></rPh></si></sst>",
        'xl/worksheets/first.xml' => "<worksheet {$main}><sheetData><row r=\"1\"><c r=\"A1\" t=\"s\"><v>0</v></c></row><row r=\"3\"><c r=\"A3\" t=\"s\"><v>1</v></c><c r=\"C3\"><v>0.10000000000000001</v></c><c r=\"D3\"><f>1+1</f><v>2</v></c><c r=\"E3\" t=\"e\"><v>#REF!</v></c></row></sheetData></worksheet>",
    ]);
    $read = fn (string $contents, int $max = 10) => app(SheetReader::class)->read(sheet($contents), $max);

    expect($read($bytes))->toBe([1 => ['Name'], 3 => ['Rich text', '', '0.1', '2', '']])
        // Arabic Windows, and tabs.
        ->and($read((string) iconv('UTF-8', 'Windows-1256', "الاسم\tالمدينة\nأحمد\tجدة\n")))->toBe([1 => ['الاسم', 'المدينة'], 2 => ['أحمد', 'جدة']]);

    $sheet = fn (string $xml) => workbook(['xl/worksheets/sheet1.xml' => $xml]);

    foreach ([
        "PK\x03\x04 not really",
        "\xD0\xCF\x11\xE0\0\0",
        workbook(['readme.txt' => 'hi']),
        $sheet('<!DOCTYPE x [<!ENTITY a "aaaa">]><worksheet><sheetData><row><c t="str"><v>&a;</v></c></row></sheetData></worksheet>'),
        $sheet(str_repeat(' ', 21 * 1024 * 1024)),
        str_repeat("row\n", 11),
        str_repeat("\n", 6000).'late',
        str_repeat('x', 1024 * 1024 + 1),
    ] as $bad) {
        expect(fn () => $read($bad))->toThrow(ValidationException::class);
    }
});

it('refuses files it can’t use, and says why', function () {
    [$owner, $company] = memberOf();

    foreach ([
        ["Phone\n0500\n", 'list.csv', 'No “Name” column was found'],
        ["Name\n", 'list.csv', 'no rows'],
        ["Name\n".implode("\n", range(1, 501)), 'list.csv', 'up to 500 rows'],
        ["Name\nA", 'list.pdf', 'xlsx'],
    ] as [$contents, $name, $why]) {
        $this->actingAs($owner)->post(importRoute('preview', $company, 'clients'), ['file' => sheet($contents, $name)])->assertSessionHasErrors('file');
        expect(session('errors')->first('file'))->toContain($why);
    }
});

it('understands numbers and dates as people write them', function () {
    expect(array_map(CellText::number(...), ['1,250.50', '١٢٫٥', '12,5', ' 7 ', 'ten']))->toBe(['1250.50', '12.5', '12,5', '7', 'ten'])
        ->and(array_map(CellText::date(...), ['46086', '5/3/2027', '٢٠٢٧/٣/٥', '2027-03-05 00:00:00', '31/2/2027', 'soon']))
        ->toBe(['2026-03-05', '2027-03-05', '2027-03-05', '2027-03-05', '31/2/2027', 'soon'])
        ->and(CellText::key(' الإسم  *'))->toBe(CellText::key('الاسم'));
});

it('invites people from an Excel file too', function () {
    [$owner, $company] = memberOf();
    $bytes = app(SheetWriter::class)->write([['البريد', 'الاسم'], ['new@example.test', 'سارة']]);

    $this->actingAs($owner)->post(route('invitations.import.preview', $company), ['file' => sheet($bytes, 'people.xlsx')])->assertSessionHasNoErrors();

    expect(session(SessionKey::FLASH_DATA)['importPreview'][0])->toMatchArray(['email' => 'new@example.test', 'name' => 'سارة', 'error' => null]);
});
