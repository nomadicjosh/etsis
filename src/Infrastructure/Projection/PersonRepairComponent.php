<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

enum PersonRepairComponent: string
{
    case Identifier = 'identifier';
    case AccountLink = 'account_link';
    case Person = 'person';
    case Contact = 'contact';
    case Addresses = 'addresses';
    case EmergencyContacts = 'emergency_contacts';
    case Education = 'education';
    case ContactAndAddresses = 'contact_addresses';
    case AllProfileViews = 'all_profile_views';

    /** @return list<self> */
    public function targets(): array
    {
        return match ($this) {
            self::ContactAndAddresses => [self::Contact, self::Addresses],
            self::AllProfileViews => [self::Contact, self::Addresses, self::EmergencyContacts, self::Education],
            default => [$this],
        };
    }

    /** @return array{string, string} */
    public function storage(): array
    {
        return match ($this) {
            self::Contact => ['sis_portal_contacts', 'encrypted_contact'],
            self::Addresses => ['sis_person_addresses', 'encrypted_addresses'],
            self::EmergencyContacts => ['sis_person_emergency_contacts', 'encrypted_contacts'],
            self::Identifier, self::AccountLink, self::Person,
            self::ContactAndAddresses, self::AllProfileViews => throw new \LogicException(
                'A repair group has no storage of its own.',
            ),
            self::Education => ['sis_person_education', 'encrypted_background'],
        };
    }
}
