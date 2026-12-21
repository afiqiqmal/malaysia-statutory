<?php

declare(strict_types=1);

namespace Afiqiqmal\MalaysiaStatutory\Enums;

/**
 * The PCB formula an employee falls under. All but the normal one tax at a flat 15%.
 */
enum PcbFormula: string
{
    case Normal = 'normal';
    case ReturningExpert = 'rep';
    case KnowledgeWorker = 'knowledge_worker';
    case CSuite = 'c_suite';
}
