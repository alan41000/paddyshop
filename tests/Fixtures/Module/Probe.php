<?php
declare(strict_types=1);

namespace app\Modules\FoundationProbe;

final class Probe
{
    public function value(): string
    {
        return 'autoload-ok';
    }
}
