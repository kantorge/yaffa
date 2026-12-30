<?php

namespace App\Enums;

/**
 * Whether items in a category need a tag (e.g. a claim number for recharges).
 * Never enforced on save: missing tags are only prompted for and listed on a report.
 */
enum CategoryTagRequirement: string
{
    case NONE = 'none';

    /** "Remind me to tag": the tag only adds context, so its balance does not matter. */
    case REQUIRED = 'required';

    /** "Tag as a claim": the tag links spending to its reimbursement, so it should balance to zero. */
    case REQUIRED_NIL = 'required_nil';

    public function requiresTag(): bool
    {
        return $this !== self::NONE;
    }

    /**
     * @return array<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
