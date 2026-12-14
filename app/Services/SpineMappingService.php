<?php

namespace App\Services;

use RuntimeException;

class SpineMappingService
{
    private const DATA_PATH = 'docs/SPINE_MAPPING_DATA.json';

    /**
     * 读取脊柱-内脏神经映射完整结构化数据。
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $path = base_path(self::DATA_PATH);

        if (! is_file($path)) {
            throw new RuntimeException('脊柱神经映射数据文件不存在：'.self::DATA_PATH);
        }

        $json = file_get_contents($path);
        $data = json_decode((string) $json, true);

        if (! is_array($data) || ! isset($data['segments']) || ! is_array($data['segments'])) {
            throw new RuntimeException('脊柱神经映射数据格式无效：'.self::DATA_PATH);
        }

        return $data;
    }
}
