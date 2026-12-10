<?php

declare(strict_types=1);

namespace Application\Modules\Example;

final class ExampleStatus
{
    private bool $action = false;
    private bool $event = false;

    public function actionReceived(): void
    {
        $this->action = true;
    }

    public function eventReceived(): void
    {
        $this->event = true;
    }

    public function enabled(): bool
    {
        return $this->action && $this->event;
    }
}
