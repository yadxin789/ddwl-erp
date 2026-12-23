<?php

namespace App\Console\Commands;

use App\Models\MasterData\Material;
use App\Support\MaterialCodeGenerator;
use App\Support\MaterialTypeRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 存量物料按现行层次码重编码
 *
 *   php artisan erp:recode-materials --dry-run
 *   php artisan erp:recode-materials
 *
 * 只改物料主数据的 material_code，以及 BOM 明细里冗余的产品编码；
 * 所有业务表都按 material_id 关联，因此换码不影响单据。
 * 已是 10 位数字编码的料号会跳过（可重复执行）。
 */
class RecodeMaterials extends Command
{
    protected $signature = 'erp:recode-materials
        {--dry-run : 只打印新旧编码对照，不写库}
        {--with-bom-code : 同时把 BOM 编码里内嵌的旧产品编码替换为新编码}';

    protected $description = '把存量物料编码迁移为 10 位层次码（大类2+中类2+流水6）';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $withBomCode = (bool) $this->option('with-bom-code');

        $materials = Material::withoutGlobalScopes()->orderBy('id')->get();
        if ($materials->isEmpty()) {
            $this->warn('库内没有物料，无需处理。');

            return self::SUCCESS;
        }

        $mapping = [];
        $rows = [];

        DB::beginTransaction();

        try {
            foreach ($materials as $material) {
                if (MaterialCodeGenerator::matchesCurrentRule($material->material_code)) {
                    continue;
                }

                $newCode = MaterialCodeGenerator::generate($material->category_code, $material->subcategory_code);
                $mapping[$material->material_code] = $newCode;
                $rows[] = [$material->material_code, $newCode, $material->category_code, $material->subcategory_code, $material->name];

                if (! $dryRun) {
                    $material->update(['material_code' => $newCode]);
                }
            }

            if (! $dryRun && $mapping !== []) {
                $this->syncDenormalized($mapping, $withBomCode);
            }

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('重编码失败：' . $e->getMessage());

            return self::FAILURE;
        }

        if ($rows === []) {
            $this->info('所有物料已是现行编码规则，无需改动。');

            return self::SUCCESS;
        }

        $this->table(['旧编码', '新编码', '大类', '中类', '物料名称'], $rows);

        $this->info(sprintf(
            '%s 共 %d 个物料%s',
            $dryRun ? '（dry-run）' : '完成',
            count($rows),
            $dryRun ? '，未写库' : '已按层次码重编'
        ));

        if (! $dryRun && $mapping !== []) {
            $this->line('提示：报表/外部打印模板里若写死了旧料号，需要同步更新。');
        }

        return self::SUCCESS;
    }

    /**
     * 同步冗余存储的产品编码（BOM 明细的 product_code、BOM 编码前缀）
     *
     * @param  array<string, string>  $mapping
     */
    private function syncDenormalized(array $mapping, bool $withBomCode): void
    {
        foreach (MaterialTypeRegistry::order() as $type) {
            $table = MaterialTypeRegistry::bomTable($type);
            foreach ($mapping as $old => $new) {
                DB::table($table)->where('product_code', $old)->update(['product_code' => $new]);
            }
        }

        if (! $withBomCode) {
            return;
        }

        $boms = DB::table('bom_headers')->select('id', 'bom_code')->get();
        foreach ($boms as $bom) {
            $code = $bom->bom_code;
            $replaced = strtr($code, $mapping);
            if ($replaced === $code) {
                continue;
            }
            if (DB::table('bom_headers')->where('bom_code', $replaced)->where('id', '!=', $bom->id)->exists()) {
                $this->warn("跳过 BOM {$code}：目标编码 {$replaced} 已存在");

                continue;
            }
            DB::table('bom_headers')->where('id', $bom->id)->update(['bom_code' => $replaced]);
            foreach (MaterialTypeRegistry::order() as $type) {
                DB::table(MaterialTypeRegistry::bomTable($type))
                    ->where('bom_header_id', $bom->id)
                    ->update(['bom_code' => $replaced]);
            }
        }
    }
}
