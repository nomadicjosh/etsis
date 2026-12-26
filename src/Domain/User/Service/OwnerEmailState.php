<?php

declare(strict_types=1);

namespace Domain\User\Service;

/** The signed-in owner's current email-verification status. A read only: it records nothing. */
interface OwnerEmailState
{
    /**
     * @return array{verified:bool,required:bool,destination_hint:string,delivery_enabled:bool,state:string,
     *     version:int,can_request:bool}
     */
    public function status(): array;
}
