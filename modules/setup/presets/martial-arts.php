<?php
/**
 * Studio type preset: martial arts school (Studio Sentry 1.20.0). Starter content the school edits afterwards.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

return [
    'label'       => 'Martial arts school',
    'description' => 'Karate and kickboxing for kids, teens and adults, with belt testing through the year.',

    'labels' => [
        'student'       => 'student',
        'students'      => 'students',
        'Student'       => 'Student',
        'Students'      => 'Students',
        'year'          => 'Training Year',
        'show'          => 'Belt Testing',
        'show_page'     => 'Belt Testing',
        'style'         => 'Program',
        'training'      => 'Previous Martial Arts Training (style and rank)',
        'see_you_again' => "We're looking forward to training with you again!",
        'in_class'      => 'on the mat',
    ],

    // Year-round training year from September
    'season'   => [ 'start_month' => 9, 'start_day' => 1, 'months' => 11, 'end_day' => 31 ],
    'settings' => [
        'default_capacity'    => 16,
        'max_classes_per_reg' => 3,
        'studio_hours'        => "Monday to Friday: 3:30 PM to 9:00 PM\nSaturday: 9:00 AM to 1:00 PM",
    ],

    'palette' => 'dojo',
    'fonts'   => [ 'heading' => 'oswald', 'body' => 'inter' ],

    'location' => 'Main Mat',
    'classes' => [
        [ 'title' => 'Little Dragons', 'category' => 'Little Dragons', 'age_min' => 4, 'age_max' => 6, 'capacity' => 12,
          'description' => 'Focus, listening, balance and coordination through fun drills and games, with the first karate basics.',
          'sessions' => [ [ 1, '16:00', '16:40' ], [ 3, '16:00', '16:40' ] ] ],
        [ 'title' => 'Youth Karate: Beginner', 'category' => 'Youth', 'age_min' => 7, 'age_max' => 12,
          'description' => 'White to yellow belt: stances, blocks, strikes, kicks and the first kata, with respect and self-control at the heart of every class.',
          'sessions' => [ [ 1, '16:45', '17:30' ], [ 3, '16:45', '17:30' ] ] ],
        [ 'title' => 'Youth Karate: Intermediate', 'category' => 'Youth', 'age_min' => 8, 'age_max' => 13,
          'description' => 'Orange to green belt: combinations, kata and light controlled sparring with full protective gear.',
          'sessions' => [ [ 2, '17:00', '18:00' ], [ 4, '17:00', '18:00' ] ] ],
        [ 'title' => 'Teen & Adult Karate', 'category' => 'Teen & Adult', 'age_min' => 13, 'age_max' => null, 'capacity' => 20,
          'description' => 'Traditional karate for teens and adults of every rank: technique, kata, self-defense and conditioning.',
          'sessions' => [ [ 2, '18:30', '19:45' ], [ 4, '18:30', '19:45' ] ] ],
        [ 'title' => 'Sparring Team', 'category' => 'Sparring', 'age_min' => 10, 'age_max' => null, 'capacity' => 12,
          'description' => 'Point-sparring tactics and tournament preparation. Green belt and above, by invitation.',
          'sessions' => [ [ 5, '17:00', '18:00' ] ] ],
        [ 'title' => 'Kickboxing Fitness', 'category' => 'Fitness', 'age_min' => 16, 'age_max' => null, 'capacity' => 20,
          'description' => 'A high-energy workout on the bags: punches, kicks and conditioning. No experience needed; gloves provided.',
          'sessions' => [ [ 1, '19:00', '20:00' ], [ 6, '09:00', '10:00' ] ] ],
        [ 'title' => 'Family Class', 'category' => 'Family', 'age_min' => 6, 'age_max' => null,
          'description' => 'Parents and children train side by side. A great way to start martial arts together.',
          'sessions' => [ [ 6, '10:15', '11:15' ] ] ],
    ],

    'instructors' => [
        [ 'name' => 'Sample Instructor', 'role' => 'Chief Instructor, 4th Degree Black Belt', 'experience' => "Has trained for twenty-five years and taught children and adults for fifteen.\n\nReplace this with your own instructors in Studio Sentry › Instructors." ],
    ],

    'holidays' => [ 'labor_day', 'thanksgiving', 'winter_break', 'memorial_day', 'independence_day' ],
    'events'   => [
        [ 'title' => 'Belt Testing', 'when' => 'quarterly', 'start_time' => '10:00', 'end_time' => '13:00', 'description' => 'Students invited by their instructor test for their next belt. Family and friends are welcome to watch.' ],
        [ 'title' => 'Bring a Friend Week', 'when' => 'first_saturday', 'days' => 7, 'description' => 'Students may bring a friend to any class this week, free.' ],
        [ 'title' => 'Self-Defense Seminar', 'when' => 'quarter_2', 'start_time' => '13:00', 'end_time' => '15:00', 'description' => 'Practical self-defense for teens and adults. Open to the public.' ],
    ],

    'waiver_title' => 'Liability Waiver & Release',
    'waiver' => "Registration is complete only after the first payment is received. I understand that martial arts training, including drills, partner work, sparring and conditioning, involves physical contact and carries an inherent risk of injury, and, being fully aware of the risks, I consent to my child (or myself) taking part in the classes, testing and events offered by {studio}. I confirm that the student is in good health and will tell the instructor about any injury or medical condition. I agree that the student will wear the required protective equipment for sparring and follow instructors' directions at all times. I release {studio}, its owners and instructors from any and all liability and assume the risks of taking part. I accept responsibility for paying tuition, the registration fee and any uniform, equipment or testing fees, and I have read and agree to the school's policies, which are on our website, {website}. I give {studio} permission to photograph and video the student and to use that material for advertising, marketing and promotion.",

    'documents' => [
        'enable' => [ 'tuition', 'dress_code', 'policies', 'conduct', 'privacy', 'terms' ],
        'tuition' => [
            'title' => 'Tuition & Fees',
            'rows' => [
                [ 'label' => 'Little Dragons, 2 classes a week', 'price' => '109', 'per' => 'month', 'note' => '' ],
                [ 'label' => 'Youth or adult, 2 classes a week', 'price' => '139', 'per' => 'month', 'note' => '' ],
                [ 'label' => 'Unlimited training', 'price' => '179', 'per' => 'month', 'note' => 'Includes Sparring Team' ],
                [ 'label' => 'Kickboxing Fitness only', 'price' => '99', 'per' => 'month', 'note' => '' ],
                [ 'label' => 'Trial: 2 weeks with uniform', 'price' => '29', 'per' => 'one time', 'note' => 'New students' ],
            ],
            'fees' => [
                [ 'label' => 'Registration', 'price' => '50', 'per' => 'year', 'note' => 'Per student' ],
                [ 'label' => 'Uniform (gi)', 'price' => '45', 'per' => 'one time', 'note' => 'First uniform included in the trial' ],
                [ 'label' => 'Sparring gear set', 'price' => '120', 'per' => 'one time', 'note' => 'Needed from orange belt' ],
                [ 'label' => 'Belt testing', 'price' => '40', 'per' => 'one time', 'note' => 'Each test' ],
            ],
            'body' => "<h3>Family discount</h3>\n<p>Second and further family members: 15% off their monthly tuition.</p>\n<h3>How to pay</h3>\n<p>Tuition is billed on the first of each month. Please give 30 days' notice in writing to stop.</p>\n<p>Questions? Call {phone} or email {email}.</p>",
        ],
        'dress_code' => [
            'title' => 'Uniform & Equipment',
            'body'  => "<h3>Uniform</h3>\n<p>A clean white gi and your current belt for every karate class. New students may train in a T-shirt and athletic pants for their first two weeks.</p>\n<h3>Sparring gear</h3>\n<p>From orange belt: headgear, gloves, foot pads, mouth guard and (for boys and men) a groin guard.</p>\n<h3>Kickboxing Fitness</h3>\n<p>Athletic clothes. Gloves and wraps are provided; your own are welcome.</p>\n<h3>Everyone</h3>\n<ul>\n<li>Train barefoot; wear sandals off the mat.</li>\n<li>Keep fingernails and toenails short.</li>\n<li>No jewelry during class.</li>\n<li>Label all gear with your name.</li>\n</ul>",
        ],
        'policies' => [
            'title' => 'School Policies',
            'body'  => "<h3>Attendance</h3>\n<p>Regular training is the key to progress. Students should attend at least twice a week to be ready for belt testing.</p>\n<h3>Belt testing</h3>\n<p>Testing is by invitation from the instructor, based on attendance, skill and attitude. Tests are held four times a year.</p>\n<h3>Safety</h3>\n<p>Students spar only under an instructor's supervision and only with full protective gear. Tell an instructor straight away about any injury.</p>\n<h3>Payments and stopping</h3>\n<p>Tuition is due on the first of each month. Please give 30 days' written notice to stop.</p>\n<h3>Drop-off and pick-up</h3>\n<p>Children under 10 must be dropped off and picked up inside the school.</p>\n<h3>Closures</h3>\n<p>If we have to close, we post it on our website and email every family.</p>",
        ],
        'conduct' => [
            'title' => 'Dojo Etiquette & Student Creed',
            'body'  => "<p>Respect is the foundation of everything we do at {studio}. Every student agrees to:</p>\n<ul>\n<li>Bow when entering and leaving the training floor.</li>\n<li>Address instructors respectfully and follow their directions.</li>\n<li>Use martial arts only in class or to protect themselves or others from harm.</li>\n<li>Control every technique and never try to hurt a training partner.</li>\n<li>Arrive on time, in a clean uniform, ready to learn.</li>\n<li>Show courtesy, integrity, perseverance and self-control, in the dojo and outside it.</li>\n</ul>\n<p>Bullying, unsafe behavior or misuse of martial arts is not accepted and may end a student's enrollment.</p>",
        ],
        'liability' => "<p>I understand that martial arts training involves physical contact and carries a risk of injury. I confirm that the student is in good health and able to take part, and will wear required protective gear for sparring. I accept these risks and release {studio}, its owners and instructors from liability for injuries that happen during normal participation, except where caused by gross negligence.</p>",
    ],

    'home' => [
        'mosaic_eyebrow' => 'Train With Us', 'mosaic_heading' => 'Programs for', 'mosaic_heading_bold' => 'Every Age',
        'mosaic_lead'    => 'Little Dragons from age four, youth and teen karate, adult classes and kickboxing fitness.',
        'videos_eyebrow' => 'In the Dojo', 'videos_heading' => 'See Our Students', 'videos_heading_bold' => 'in Action',
        'events_eyebrow' => 'Events', 'events_heading' => 'Coming', 'events_heading_bold' => 'Up',
        'events_lead'    => 'Belt testing, seminars and the days we are closed. Add any of them to your calendar in one click.',
        'spots_eyebrow'  => 'Now Enrolling', 'spots_heading' => 'Classes With', 'spots_heading_bold' => 'Room for You',
        'spots_lead'     => 'These classes still have places for new students.',
    ],
    'show_page' => [
        'eyebrow' => 'Earn Your Next Rank', 'h1' => 'Belt', 'h2' => 'Testing', 'lead' => 'Four times a year, students show what they have learned.',
        'body' => '<p>Belt testing is by invitation from your instructor. Students demonstrate basics, kata and (from orange belt) sparring in front of a panel of black belts. Family and friends are welcome to watch and cheer.</p>',
        'gallery_heading' => 'Our newest belts',
    ],
    'announcements' => [
        [ 'text' => 'Now enrolling:', 'highlight' => 'kids, teens and adults' ],
        [ 'text' => 'Try 2 weeks for $29', 'highlight' => 'uniform included' ],
        [ 'text' => 'Next belt testing:', 'highlight' => 'see our calendar' ],
    ],
    'tagline' => 'Martial arts for kids, teens and adults: confidence, discipline and fitness.',
    'about'   => "<p>{studio} teaches traditional martial arts to children, teens and adults. Our students build confidence, focus, discipline and real self-defense skills in a safe, respectful and encouraging school.</p>\n<h3>Our programs</h3>\n<p>Little Dragons for ages 4 to 6, youth and teen karate, adult karate, a competition sparring team and kickboxing fitness.</p>\n<h3>Our instructors</h3>\n<p>Every class is led by a certified black belt instructor trained in teaching children and adults safely.</p>",

    'demo' => [
        'studio_name' => 'Iron Crane Martial Arts', 'studio_email' => 'hello@example.com', 'studio_phone' => '(555) 201-5530',
        'studio_address1' => '9 Mill Road', 'studio_city' => 'Springfield', 'studio_state' => 'CT', 'studio_zip' => '06101',
    ],
];
