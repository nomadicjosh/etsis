<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

enum PersonRepairComponent: string
{
    case Contact = 'contact';
    case Addresses = 'addresses';
    case EmergencyContacts = 'emergency_contacts';
    case Education = 'education';

    /** @return array{string, string} */
    public function storage(): array
    {
        return match ($this) {
            self::Contact => ['sis_portal_contacts', 'encrypted_contact'],
            self::Addresses => ['sis_person_addresses', 'encrypted_addresses'],
            self::EmergencyContacts => ['sis_person_emergency_contacts', 'encrypted_contacts'],
            self::Education => ['sis_person_education', 'encrypted_background'],
        };
    }
}
