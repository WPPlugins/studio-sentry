<?php
/**
 * Studio type preset: any other studio (music, art, fitness, tutoring...) (Studio Sentry 1.20.0).
 * Neutral words and a small set of sample classes. Also the words a site gets when no type is set.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

return [
    'label'       => 'Other studio',
    'description' => 'Music, art, fitness or anything else: neutral wording and a few sample classes to rename.',

    'labels' => [],   // the general words in Sentry_Studio_Type::BASE_LABELS

    'season'   => [ 'start_month' => 9, 'start_day' => 8, 'months' => 9, 'end_day' => 15 ],
    'settings' => [
        'default_capacity'    => 12,
        'max_classes_per_reg' => 4,
        'studio_hours'        => "Monday to Friday: 3:00 PM to 8:00 PM\nSaturday: 9:00 AM to 1:00 PM",
    ],

    'palette' => 'purple',
    'fonts'   => [ 'heading' => 'lexend', 'body' => 'inter' ],

    'location' => 'Studio A',
    'classes' => [
        [ 'title' => 'Beginners (Kids)', 'category' => 'Kids', 'age_min' => 6, 'age_max' => 9,
          'description' => 'A first class for young students. Rename it and change the description to suit your studio.',
          'sessions' => [ [ 1, '16:00', '17:00' ] ] ],
        [ 'title' => 'Intermediate (Kids)', 'category' => 'Kids', 'age_min' => 9, 'age_max' => 12,
          'description' => 'For students with a year or more of experience.',
          'sessions' => [ [ 3, '16:00', '17:00' ] ] ],
        [ 'title' => 'Teens', 'category' => 'Teens', 'age_min' => 13, 'age_max' => 18,
          'description' => 'A class for teens of every level.',
          'sessions' => [ [ 2, '17:30', '18:30' ] ] ],
        [ 'title' => 'Adults', 'category' => 'Adults', 'age_min' => 18, 'age_max' => null,
          'description' => 'An evening class for adults, beginners welcome.',
          'sessions' => [ [ 4, '19:00', '20:00' ] ] ],
    ],

    'instructors' => [
        [ 'name' => 'Sample Teacher', 'role' => 'Founder', 'experience' => "Replace this with your own teachers in Studio Sentry › Instructors." ],
    ],

    'holidays' => [ 'labor_day', 'thanksgiving', 'winter_break', 'memorial_day' ],
    'events'   => [
        [ 'title' => 'First Day of Classes', 'when' => 'season_start', 'description' => 'Classes start for the new season.' ],
        [ 'title' => 'End of Season Showcase', 'when' => 'show', 'start_time' => '14:00', 'end_time' => '16:00', 'description' => 'Students share what they have learned this season. Family and friends welcome.' ],
    ],

    'waiver_title' => 'Acknowledgment & Release',
    'waiver' => '',   // the plugin's standard waiver (Sentry_Settings::WAIVER_DEFAULT)

    'documents' => [
        'enable'    => [ 'tuition', 'policies', 'conduct', 'privacy', 'terms' ],
        'tuition'   => [
            'rows' => [
                [ 'label' => '1 class a week', 'price' => '75', 'per' => 'month', 'note' => '' ],
                [ 'label' => '2 classes a week', 'price' => '135', 'per' => 'month', 'note' => '' ],
            ],
            'fees' => [
                [ 'label' => 'Registration', 'price' => '35', 'per' => 'year', 'note' => 'Per family, each season' ],
                [ 'label' => 'Materials', 'price' => '25', 'per' => 'season', 'note' => '' ],
            ],
        ],
    ],

    'home' => [],          // the Homepage defaults
    'show_page' => [
        'eyebrow' => 'End of Season', 'h1' => 'Student', 'h2' => 'Showcase', 'lead' => 'A chance to share what our students have learned.',
        'body' => '', 'gallery_heading' => 'Moments from the showcase',
    ],
    'announcements' => [
        [ 'text' => 'Registration is open', 'highlight' => 'for the new season' ],
        [ 'text' => 'Free trial class:', 'highlight' => 'call to schedule' ],
    ],
    'tagline' => 'Classes for every age and level.',
    'about'   => "<p>{studio} offers classes for children, teens and adults in a friendly, encouraging studio. Tell visitors your story here: when you opened, what you teach and what makes your studio special.</p>",

    'demo' => [
        'studio_name' => 'Harmony Arts Studio', 'studio_email' => 'hello@example.com', 'studio_phone' => '(555) 201-3300',
        'studio_address1' => '75 Park Avenue', 'studio_city' => 'Springfield', 'studio_state' => 'CT', 'studio_zip' => '06101',
    ],
];
