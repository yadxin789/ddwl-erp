<?php

namespace App\Support\BomImport;

/**
 * 导入配置注册表：识别来源软件 + 取列映射
 */
class ProfileRegistry
{
    /** @return array<string, ImportProfile> */
    public static function all(): array
    {
        static $profiles = null;
        if ($profiles !== null) {
            return $profiles;
        }

        $profiles = [];
        foreach (config('bom-import-profiles', []) as $key => $config) {
            $profiles[$key] = ImportProfile::fromConfig($key, $config);
        }

        return $profiles;
    }

    public static function get(?string $key): ImportProfile
    {
        $all = self::all();
        if ($key && isset($all[$key])) {
            return $all[$key];
        }

        return $all['generic'] ?? ImportProfile::fromConfig('generic', []);
    }

    /**
     * 自动识别：取评分最高的专用配置，分不够则用通用配置
     *
     * @param  array<int, string>  $headers
     */
    public static function detect(array $headers): ImportProfile
    {
        $best = null;
        $bestScore = 0;

        foreach (self::all() as $key => $profile) {
            if ($key === 'generic') {
                continue;
            }
            $score = $profile->score($headers);
            if ($score > $bestScore) {
                $best = $profile;
                $bestScore = $score;
            }
        }

        // 至少命中 2 个关键列（3 分）才认为是专用格式
        if ($best !== null && $bestScore >= 3 && count($best->mapHeaders($headers)['matched']) >= 2) {
            return $best;
        }

        return self::get('generic');
    }

    /** @return array<string, string> key => label */
    public static function options(): array
    {
        $options = [];
        foreach (self::all() as $key => $profile) {
            $options[$key] = $profile->label;
        }

        return $options;
    }
}
