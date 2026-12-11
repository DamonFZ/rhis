<?php

namespace App\Http\Requests\Api\V1;

/**
 * 更新评估记录：所有字段均为可选（部分更新），规则与新建一致。
 */
class UpdateAssessmentRequest extends StoreAssessmentRequest {}
