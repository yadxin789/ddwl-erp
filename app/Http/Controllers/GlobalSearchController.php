<?php

namespace App\Http\Controllers;

use App\Services\GlobalSearchService;
use Illuminate\Http\Request;

/**
 * 全局搜索页 + Ctrl+K 命令面板数据接口。
 */
class GlobalSearchController extends Controller
{
    public function __construct(protected GlobalSearchService $search)
    {
    }

    public function index(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        $groups = $q !== '' ? $this->search->search($q, 10) : [];
        $total = array_sum(array_map(fn ($g) => count($g['items']), $groups));

        return view('search.index', compact('q', 'groups', 'total'));
    }

    public function quick(Request $request)
    {
        $q = trim((string) $request->input('q', ''));

        if (mb_strlen($q) < 1) {
            return response()->json(['q' => $q, 'groups' => [], 'flat' => [], 'total' => 0]);
        }

        $groups = $this->search->search($q, 5);
        $flat = $this->search->flat($q, 5);

        return response()->json([
            'q' => $q,
            'groups' => $groups,
            'flat' => $flat,
            'total' => count($flat),
        ]);
    }
}
