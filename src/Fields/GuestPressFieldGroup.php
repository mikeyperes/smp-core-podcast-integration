<?php

namespace SMP\Podcast\Fields;

use SMP\Podcast\Frontend\EpisodeData;

/** The two fields a press release needs of a guest and their profile does not have: their company and its website. */
final class GuestPressFieldGroup {
    public const GROUP_KEY = 'group_podcast_guest_press';
    public const COMPANY = 'press_company';
    public const COMPANY_URL = 'press_company_url';

    /** The group, shown on every kind of guest profile. @return array<string,mixed> */
    public static function definition(): array {
        return [
            'key' => self::GROUP_KEY,
            'title' => 'Press Release',
            'fields' => [
                [ 'key' => 'field_podcast_guest_press_company', 'label' => 'Company', 'name' => self::COMPANY, 'type' => 'text', 'instructions' => 'Named in press releases about this person\'s episodes.' ],
                [ 'key' => 'field_podcast_guest_press_company_url', 'label' => 'Company website', 'name' => self::COMPANY_URL, 'type' => 'url', 'instructions' => 'A full web address.' ],
            ],
            'location' => array_map( static fn ( string $type ): array => [ [ 'param' => 'post_type', 'operator' => '==', 'value' => $type ] ], EpisodeData::guest_types() ),
            'position' => 'side',
            'active' => true,
            'show_in_rest' => 0,
        ];
    }

    /** What the group holds, for the plugin's field list. @return array<int,string> */
    public static function field_labels(): array {
        return [ 'Company', 'Company website' ];
    }
}
