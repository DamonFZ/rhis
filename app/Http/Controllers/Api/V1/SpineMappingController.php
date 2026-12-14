<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\SpineMappingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class SpineMappingController extends Controller
{
    public function __construct(private readonly SpineMappingService $spineMappingService) {}

    /**
     * 只读返回完整脊柱-内脏神经映射数据，供移动端在线同步。
     */
    public function show(): JsonResponse
    {
        return ApiResponse::success($this->spineMappingService->data());
    }
}
