<?php

declare(strict_types=1);

namespace Modules\Pay\Domain\Enums;

/** Why a pay line was opened (ADR 0054, decision 4). */
enum PayRecordReason: string
{
    case Hire = 'hire';
    case Promotion = 'promotion';
    case StepIncrement = 'step_increment';
    case Demotion = 'demotion';
    case ScaleChange = 'scale_change';
    case Correction = 'correction';
    case Secondment = 'secondment';
    case Other = 'other';
}
