<?php

namespace Tests\Feature;

use App\Models\MasterData\Material;
use App\Models\Organization\User;
use App\Support\MaterialCodeGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * 物料编码：电子制造业层次码
 *
 *  10 位纯数字 = 大类 2 + 中类 2 + 流水 6
 *  例：0101000001 = 电子元器件 / 电阻器 / 第 1 个料号
 */
class MaterialCodingTest extends TestCase
{
    use DatabaseTransactions;

    private string $suffix;

    protected function setUp(): void
    {
        parent::setUp();
        $this->suffix = substr((string) uniqid(), -6);
    }

    public function test_code_follows_category_and_subcategory_hierarchy(): void
    {
        $code = MaterialCodeGenerator::generate('EL', 'EL-R');

        $this->assertMatchesRegularExpression('/^0101\d{6}$/', $code, '电阻料号应为 01(电子元器件)+01(电阻器)+6位流水');
        $this->assertSame(10, strlen($code));

        $resistor = Material::create([
            'material_code' => $code,
            'category_code' => 'EL',
            'subcategory_code' => 'EL-R',
            'material_type' => 'electronic',
            'name' => '编码测试电阻' . $this->suffix,
            'spec' => '0603 1K',
            'unit' => 'PCS',
            'status' => 1,
            'approval_status' => 'approved',
        ]);

        $this->assertSame('0101', substr($resistor->material_code, 0, 4));
    }

    public function test_serials_increase_per_subcategory_and_do_not_cross_contaminate(): void
    {
        $firstResistor = MaterialCodeGenerator::generate('EL', 'EL-R');
        $secondResistor = MaterialCodeGenerator::generate('EL', 'EL-R');
        $capacitor = MaterialCodeGenerator::generate('EL', 'EL-C');
        $screw = MaterialCodeGenerator::generate('ST', 'ST-SC');

        $this->assertSame((int) substr($firstResistor, 4) + 1, (int) substr($secondResistor, 4), '同中类流水应连号');
        $this->assertSame('0102', substr($capacitor, 0, 4));
        $this->assertSame('0202', substr($screw, 0, 4));
        $this->assertNotSame(substr($firstResistor, 0, 4), substr($capacitor, 0, 4));
    }

    public function test_unknown_subcategory_falls_back_to_undefined_code(): void
    {
        $code = MaterialCodeGenerator::generate('EL');

        $this->assertSame('0100', substr($code, 0, 4), '未指定中类时中类码为 00');
    }

    public function test_unknown_category_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MaterialCodeGenerator::generate('XX', 'EL-R');
    }

    public function test_coding_config_covers_dictionary(): void
    {
        $categoryCodes = config('material-coding.category_codes');
        $subCodes = config('material-coding.subcategory_codes');
        $labels = config('material-coding.subcategory_labels');

        $this->assertCount(10, $categoryCodes, '物料大类应为 10 个');
        foreach ($categoryCodes as $code) {
            $this->assertMatchesRegularExpression('/^\d{2}$/', $code);
        }
        $this->assertSame(count($categoryCodes), count(array_unique($categoryCodes)), '大类数字码不可重复');

        $this->assertGreaterThanOrEqual(40, count($subCodes), '中类字典应覆盖全部分类');
        foreach ($subCodes as $code) {
            $this->assertMatchesRegularExpression('/^\d{2}$/', $code);
        }
        $pairs = [];
        foreach (array_keys($subCodes) as $subCode) {
            $this->assertArrayHasKey($subCode, $labels, "中类 {$subCode} 缺少中文名");

            $category = explode('-', $subCode)[0];
            $this->assertArrayHasKey($category, $categoryCodes, "中类 {$subCode} 的大类未登记");
            $pairs[] = $category . '|' . $subCodes[$subCode];
        }

        $this->assertSame(count($pairs), count(array_unique($pairs)), '同一大类内的中类数字码不可重复');
    }

    public function test_recode_command_migrates_legacy_codes_and_is_idempotent(): void
    {
        $legacy = Material::create([
            'material_code' => 'LEG-' . $this->suffix,
            'category_code' => 'ST',
            'subcategory_code' => 'ST-CS',
            'material_type' => 'structural',
            'name' => '旧编码外壳' . $this->suffix,
            'spec' => 'ABS',
            'unit' => 'PCS',
            'status' => 1,
            'approval_status' => 'approved',
        ]);

        $this->artisan('erp:recode-materials', ['--dry-run' => true])->assertExitCode(0);
        $this->assertSame('LEG-' . $this->suffix, $legacy->refresh()->material_code, 'dry-run 不应写库');

        $this->artisan('erp:recode-materials')->assertExitCode(0);
        $newCode = $legacy->refresh()->material_code;
        $this->assertMatchesRegularExpression('/^02\d{8}$/', $newCode, '结构件应落到 02 大类');

        $this->artisan('erp:recode-materials')->assertExitCode(0);
        $this->assertSame($newCode, $legacy->refresh()->material_code, '重复执行不应改变已符合规则的料号');
    }

    public function test_reserved_serial_block_does_not_disturb_normal_sequence(): void
    {
        $prefix = MaterialCodeGenerator::prefix('EL', 'EL-R');
        $reservedCode = $prefix . (900000 + random_int(1, 99999));

        Material::firstOrCreate(['material_code' => $reservedCode], [
            'category_code' => 'EL',
            'subcategory_code' => 'EL-R',
            'material_type' => 'electronic',
            'name' => '保留号段测试电阻' . $this->suffix,
            'spec' => '0603 1K',
            'unit' => 'PCS',
            'status' => 1,
            'approval_status' => 'approved',
        ]);

        $code = MaterialCodeGenerator::generate('EL', 'EL-R');

        $this->assertLessThan(900000, (int) substr($code, 4), '保留号段不应把自动发码推入 900000+');
        $this->assertSame($prefix, substr($code, 0, 4));
    }

    public function test_material_create_page_shows_coded_subcategory_select(): void
    {
        $user = User::orderBy('id')->firstOrFail();
        $user->givePermissionTo(['material.create', 'material.list']);

        $this->actingAs($user)->get(route('materials.create'))
            ->assertOk()
            ->assertSee('subcategorySelect', false)
            ->assertSee('EL-R', false);
    }
}
