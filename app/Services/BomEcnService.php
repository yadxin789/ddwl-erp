<?php

namespace App\Services;

use App\Models\Bom\BomEcn;
use App\Models\Bom\BomEcnEvent;
use App\Models\Bom\BomHeader;
use App\Models\MasterData\Material;
use App\Support\MaterialTypeRegistry;
use Illuminate\Support\Facades\DB;

/**
 * ECN 变更中心：编号、状态机、变更明细、应用到 BOM、时间线。
 *
 * 状态机：draft → submitted → approved → applied → closed
 *                    ↘ rejected（可再编辑回 draft）
 */
class BomEcnService
{
    public function __construct(
        protected BomStructureService $structure,
        protected BomSnapshotService $snapshots
    ) {
    }

    public function nextNo(): string
    {
        $prefix = 'ECN-'.now()->format('Ym').'-';
        $count = BomEcn::where('ecn_no', 'like', $prefix.'%')->count() + 1;

        do {
            $no = $prefix.str_pad((string) $count, 3, '0', STR_PAD_LEFT);
            $count++;
        } while (BomEcn::where('ecn_no', $no)->exists());

        return $no;
    }

    /** @param array<int, array<string, mixed>> $items */
    public function create(BomHeader $bom, array $data, array $items = [], ?int $userId = null): BomEcn
    {
        $ecn = BomEcn::create([
            'ecn_no' => $this->nextNo(),
            'bom_header_id' => $bom->id,
            'title' => $data['title'],
            'change_type' => $data['change_type'] ?? 'design',
            'status' => 'draft',
            'reason' => $data['reason'] ?? null,
            'impact' => $data['impact'] ?? null,
            'effective_date' => $data['effective_date'] ?? now()->toDateString(),
            'items' => array_values($items),
            'requested_by' => $userId ?? auth()->id(),
        ]);

        $this->log($ecn, 'created', '创建变更单', $userId);

        return $ecn;
    }

    public function submit(BomEcn $ecn, ?int $userId = null, ?string $comment = null): BomEcn
    {
        $this->assertStatus($ecn, ['draft', 'rejected']);
        $ecn->update(['status' => 'submitted']);
        $this->log($ecn, 'submitted', $comment, $userId);

        return $ecn;
    }

    public function approve(BomEcn $ecn, ?int $userId = null, ?string $comment = null): BomEcn
    {
        $this->assertStatus($ecn, ['submitted']);
        $ecn->update([
            'status' => 'approved',
            'approved_by' => $userId ?? auth()->id(),
            'approved_at' => now(),
        ]);
        $this->log($ecn, 'approved', $comment, $userId);

        return $ecn;
    }

    public function reject(BomEcn $ecn, ?int $userId = null, ?string $comment = null): BomEcn
    {
        $this->assertStatus($ecn, ['submitted']);
        $ecn->update(['status' => 'rejected']);
        $this->log($ecn, 'rejected', $comment, $userId);

        return $ecn;
    }

    /**
     * 应用到 BOM：按 items 逐条 add / update / remove，随后升版并自动快照。
     * 变更后 BOM 退回 draft，需要重新审批——与"变更必须重审"的业务规则一致。
     */
    public function apply(BomEcn $ecn, ?int $userId = null): array
    {
        $this->assertStatus($ecn, ['approved']);
        $bom = $ecn->bom;
        if (! $bom) {
            throw new \DomainException('变更单未关联有效 BOM');
        }

        $applied = 0;
        $skipped = [];

        DB::transaction(function () use ($ecn, $bom, &$applied, &$skipped, $userId) {
            foreach ((array) $ecn->items as $item) {
                $type = (string) ($item['type'] ?? '');
                $action = (string) ($item['action'] ?? 'update');
                $materialId = (int) ($item['material_id'] ?? 0);

                if (! MaterialTypeRegistry::has($type) || ! $materialId) {
                    $skipped[] = $item;

                    continue;
                }

                $table = MaterialTypeRegistry::bomTable($type);
                $exists = DB::table($table)
                    ->where('bom_header_id', $bom->id)
                    ->where('material_id', $materialId)
                    ->exists();

                if ($action === 'remove') {
                    $line = DB::table($table)
                        ->where('bom_header_id', $bom->id)
                        ->where('material_id', $materialId)
                        ->first();
                    if ($line) {
                        $this->structure->removeItem($bom, $type, (int) $line->id);
                        $applied++;
                    } else {
                        $skipped[] = $item;
                    }

                    continue;
                }

                if ($exists) {
                    DB::table($table)
                        ->where('bom_header_id', $bom->id)
                        ->where('material_id', $materialId)
                        ->update([
                            'qty' => (float) ($item['qty'] ?? 1),
                            'unit' => $item['unit'] ?? null,
                            'loss_rate' => (float) ($item['loss_rate'] ?? 0),
                            'remark' => $item['remark'] ?? null,
                            'updated_at' => now(),
                        ]);
                    $applied++;
                } else {
                    $material = Material::withoutGlobalScopes()->find($materialId);
                    if (! $material) {
                        $skipped[] = $item;

                        continue;
                    }
                    $this->structure->addItem($bom, $type, [
                        'material_id' => $materialId,
                        'qty' => (float) ($item['qty'] ?? 1),
                        'unit' => $item['unit'] ?: $material->unit,
                        'loss_rate' => (float) ($item['loss_rate'] ?? 0),
                        'remark' => $item['remark'] ?? null,
                    ]);
                    $applied++;
                }
            }

            $this->structure->syncLegacy($bom);

            $bom->update([
                'version' => $this->bumpVersion((string) $bom->version),
                'status' => 'draft',
                'approved_by' => null,
                'approved_at' => null,
                'effective_date' => $ecn->effective_date?->toDateString() ?? now()->toDateString(),
            ]);

            $ecn->update(['status' => 'applied', 'applied_at' => now()]);
            $this->log($ecn, 'applied', "应用 {$applied} 行变更，BOM 升版为 {$bom->version}", $userId);
            $this->snapshots->capture($bom->fresh(), 'ECN '.$ecn->ecn_no, '变更生效自动快照', $userId);
        });

        return ['applied' => $applied, 'skipped' => $skipped, 'version' => $bom->fresh()->version];
    }

    public function close(BomEcn $ecn, ?int $userId = null, ?string $comment = null): BomEcn
    {
        $this->assertStatus($ecn, ['applied', 'rejected']);
        $ecn->update(['status' => 'closed']);
        $this->log($ecn, 'closed', $comment, $userId);

        return $ecn;
    }

    public function log(BomEcn $ecn, string $action, ?string $comment = null, ?int $userId = null): BomEcnEvent
    {
        return BomEcnEvent::create([
            'bom_ecn_id' => $ecn->id,
            'action' => $action,
            'comment' => $comment,
            'actor_id' => $userId ?? auth()->id(),
            'created_at' => now(),
        ]);
    }

    public function bumpVersion(string $version): string
    {
        if (preg_match('/^V(\d+)$/i', trim($version), $m)) {
            return 'V'.((int) $m[1] + 1);
        }

        return $version.'+1';
    }

    private function assertStatus(BomEcn $ecn, array $allowed): void
    {
        if (! in_array($ecn->status, $allowed, true)) {
            $labels = implode('/', array_map(fn ($s) => BomEcn::STATUSES[$s] ?? $s, $allowed));
            throw new \DomainException("变更单当前状态为「{$ecn->statusLabel()}」，仅允许从 {$labels} 操作");
        }
    }
}
