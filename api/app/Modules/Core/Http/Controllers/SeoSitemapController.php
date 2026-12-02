<?php

namespace App\Modules\Core\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SeoSitemapController
{
    public function __invoke(Request $request)
    {
        $data = $request->validate(['page' => 'sometimes|integer|min:1|max:1000000', 'per_page' => 'sometimes|integer|min:1|max:1000']);
        $active = DB::table('modules')->where('is_active', true)->whereIn('slug', ['sip', 'lazsip', 'sarsip', 'academy', 'tanwir', 'ojol', 'teknisi'])->pluck('slug')->all();
        $sources = [
            ['sip', 'sip_news', 'id', '/berita/', ['status' => ['published']], null],
            ['sip', 'sip_program_bantuan', 'slug', '/program-bantuan/', [], null],
            ['lazsip', 'lazsip_news', 'id', '/lazsip/berita/', ['status' => ['published']], null],
            ['lazsip', 'lazsip_articles', 'id', '/lazsip/artikel/', ['status' => ['published']], null],
            ['lazsip', 'lazsip_campaigns', 'id', '/lazsip/donasi/', ['status' => ['active', 'completed']], null],
            ['lazsip', 'lazsip_programs', 'id', '/lazsip/program/', [], null],
            ['sarsip', 'sarsip_entries', 'id', '/sarsip/berita/', ['kind' => ['berita'], 'status' => ['published', 'completed']], 'updated_at'],
            ['sarsip', 'sarsip_entries', 'id', '/sarsip/campaign/', ['kind' => ['campaign'], 'status' => ['published', 'completed']], 'updated_at'],
            ['sarsip', 'sarsip_entries', 'id', '/sarsip/kegiatan/', ['kind' => ['kegiatan'], 'status' => ['published', 'completed']], 'updated_at'],
            ['academy', 'zakat_academy_courses', 'slug', '/academy/program/', ['is_published' => [true]], 'updated_at'],
        ];
        $queries = [];
        $total = 0;
        foreach ($sources as [$module,$table,$key,$prefix,$filters,$modified]) {
            if (! in_array($module, $active, true) || ! Schema::hasTable($table)) {
                continue;
            }
            $query = DB::table($table)->whereNotNull($key)->where($key, 'not like', 'preview-%');
            foreach ($filters as $column => $values) {
                $query->whereIn($column, $values);
            }
            if ($module === 'academy') {
                $query->whereNull('cohort_id')->where('is_simulation', false);
            }
            $count = $query->count();
            $total += $count;
            $queries[] = [$query, $count, $key, $prefix, $modified];
        }
        $page = (int) ($data['page'] ?? 1);
        $perPage = (int) ($data['per_page'] ?? 1000);
        $offset = ($page - 1) * $perPage;
        $remaining = $perPage;
        $entries = [];
        foreach ($queries as [$query,$count,$key,$prefix,$modified]) {
            if (! $remaining) {
                break;
            }
            if ($offset >= $count) {
                $offset -= $count;

                continue;
            }
            $columns = [$key];
            if ($modified) {
                $columns[] = $modified;
            }
            $rows = $query->orderBy($key)->skip($offset)->take($remaining)->get($columns);
            foreach ($rows as $row) {
                $entries[] = ['path' => $prefix.rawurlencode($row->$key), 'lastModified' => $modified && $row->$modified ? CarbonImmutable::parse($row->$modified, config('app.timezone'))->utc()->toIso8601String() : null];
            }
            $remaining -= count($rows);
            $offset = 0;
        }

        return response()->json(['data' => $entries, 'modules' => $active, 'current_page' => $page, 'last_page' => max(1, (int) ceil($total / $perPage)), 'total' => $total])
            ->header('Cache-Control', 'public, max-age=300');
    }
}
