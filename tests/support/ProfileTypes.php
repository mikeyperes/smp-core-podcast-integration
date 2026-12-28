<?php
/** Stand in for the configured profile provider in isolated tests. */
namespace SMP\VerifiedProfiles\ProfileTypes;

/** Use one unambiguous profile destination. */
final class ProfileTypes {
    /** Match the live provider's single-type API. */
    public static function guest_type(): string {
        return 'podcast-guest';
    }
}
