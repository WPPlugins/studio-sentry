<?php
/**
 * Editable email template content with merge tag support.
 * Templates are stored in sentry_settings as JSON.
 * HTML layout/branding is fixed; saved wording (from Studio Sentry Pro's editor screen) is always used.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Email_Templates {

    /**
     * Available merge tags by template type.
     */
    public static function get_merge_tags( $type = '' ) {
        $common = [
            '{student_name}'  => 'Student\'s full name',
            '{parent_name}'  => 'Parent/guardian name',
            '{season}'       => 'Season (e.g., ' . Sentry_Settings::get_season_label() . ')',
            '{studio_phone}' => 'Studio phone number',
            '{studio_email}' => 'Studio email address',
        ];

        $specific = [
            'registration_pending' => [
                '{class_list}' => 'Table of selected classes (auto-generated)',
            ],
            'registration_confirmed' => [
                '{class_list}' => 'Table of selected classes (auto-generated)',
            ],
            'registration_waitlisted' => [
                '{class_title}' => 'Name of the waitlisted class',
            ],
            'registration_cancelled' => [
                '{class_title}' => 'Name of the cancelled class',
            ],
        ];
        // 2.0.0: Studio Sentry Pro adds the tags for its emails.
        $specific = apply_filters( 'sentry_email_merge_tags', $specific );

        if ( $type ) {
            return array_merge( $common, $specific[ $type ] ?? [] );
        }
        return $common;
    }

    /**
     * Default template content for each type.
     * Each has: heading, body, closing
     */
    public static function get_defaults() {
        // 1.20.0: the studio type's words (Studio Sentry › Setup); the general words when no type is set
        $L = class_exists( 'Sentry_Studio_Type' ) ? Sentry_Studio_Type::labels() : [ 'see_you_again' => "We're looking forward to seeing you again next season!", 'in_class' => 'in class' ];
        $defaults = [
            'registration_pending' => [
                'heading' => 'Registration Received',
                'body'    => "We've received the registration for {student_name} for the following classes:\n\n{class_list}\n\nYour registration is pending review. You'll receive a confirmation email once it has been processed. Registration is complete only after first payment is received.",
                'closing' => "Questions? Give us a call at {studio_phone}.",
            ],
            'registration_confirmed' => [
                'heading' => "You're In! Registration Confirmed ✓",
                'body'    => "Great news! {student_name}'s registration has been confirmed for:\n\n{class_list}\n\nPlease remember to complete your tuition payment if you haven't already. The Policies & Procedures, Tuition Schedule, and Dress Code are all available on our website.",
                'closing' => "We can't wait to see {student_name} " . $L['in_class'] . '!',
            ],
            'registration_waitlisted' => [
                'heading' => 'Waitlist Notification',
                'body'    => "{student_name} has been placed on the waitlist for {class_title}. We'll notify you as soon as a spot opens up.",
                'closing' => "If you have questions or would like to discuss alternatives, please call us at {studio_phone}.",
            ],
            'registration_cancelled' => [
                'heading' => 'Registration Cancelled',
                'body'    => "The registration for {student_name} in {class_title} has been cancelled.",
                'closing' => "If this was a mistake or you have questions, please call us at {studio_phone}.",
            ],
        ];
        // 2.0.0: Studio Sentry Pro adds the wording for its emails.
        return apply_filters( 'sentry_email_template_defaults', $defaults, $L );
    }

    /**
     * Get the saved (or default) template content for a type.
     */
    public static function get_template( $type ) {
        $defaults = self::get_defaults();
        $default  = $defaults[ $type ] ?? [ 'heading' => '', 'body' => '', 'closing' => '' ];

        // Saved wording is always used; the standard wording when none is saved.
        $saved = Sentry_Settings::get( 'email_template_' . $type, '' );
        if ( $saved ) {
            $parsed = json_decode( $saved, true );
            if ( is_array( $parsed ) ) {
                return array_merge( $default, $parsed );
            }
        }

        return $default;
    }

    /**
     * Process merge tags in a string.
     */
    public static function process_tags( $text, $data ) {
        $tags = [
            '{student_name}'  => $data['dancer_name'] ?? '',
            '{dancer_name}'   => $data['dancer_name'] ?? '', // 1.19.1: old tag, still filled in for templates saved with it
            '{parent_name}'  => $data['parent_name'] ?? '',
            '{season}'       => $data['season'] ?? Sentry_Settings::get_season_label(),
            '{studio_phone}' => Sentry_Settings::get( 'studio_phone', '' ),
            '{studio_email}' => Sentry_Settings::public_email(),
            '{class_title}'  => $data['class_title'] ?? '',
        ];
        // 2.4.1: other plugins fill in their emails' own tags (Studio Sentry Pro: tokens and wait list details)
        $tags = (array) apply_filters( 'sentry_email_tag_values', $tags, $data );

        // 2.4.1: a sentence built around a detail the studio has not filled in (no phone number:
        // "Give us a call at .") is left out instead of sent with a gap.
        foreach ( [ '{studio_phone}', '{studio_email}' ] as $t ) {
            if ( isset( $tags[ $t ] ) && trim( (string) $tags[ $t ] ) === '' ) {
                // The sentence, with the space before it, and a lead-in such as "Questions?" right before it.
                $text = preg_replace( '/(?:[ \t]*\bQuestions\?)?[ \t]*[^.!?\n]*' . preg_quote( $t, '/' ) . '[^.!?\n]*[.!?]?/i', '', $text );
                $text = preg_replace( '/^[ \t]+/m', '', $text );
            }
        }
        // {class_list} is left in place for body_to_html, which draws the class table; anywhere else it is removed.
        $result = str_replace( array_keys( $tags ), array_values( $tags ), $text );
        return $result;
    }

    /**
     * Convert plain text body to styled HTML paragraphs.
     * Handles {class_list} tag specially.
     */
    public static function body_to_html( $body, $data, $heading_color = '#7C3AED' ) {
        // Process merge tags first (process_tags leaves {class_list} for the table below)
        $processed = self::process_tags( $body, $data );

        // Handle {class_list} — replace with rendered class table
        if ( strpos( $processed, '{class_list}' ) !== false ) {
            $classes = $data['classes'] ?? [];
            $class_html = '';
            if ( ! empty( $classes ) ) {
                $rows = '';
                foreach ( $classes as $c ) {
                    $t = esc_html( $c['title'] ?? '' );
                    $d = esc_html( $c['day'] ?? '' );
                    $tm = esc_html( $c['time'] ?? '' );
                    $rows .= "<tr><td style='padding:8px 12px; border-bottom:1px solid #f0f0f0; font-weight:600;'>{$t}</td><td style='padding:8px 12px; border-bottom:1px solid #f0f0f0; color:#888;'>{$d}</td><td style='padding:8px 12px; border-bottom:1px solid #f0f0f0; color:#888;'>{$tm}</td></tr>";
                }
                $class_html = "<table style='width:100%; border-collapse:collapse; margin:16px 0; background:#FAFAFA; border-radius:8px; overflow:hidden;'><thead><tr style='background:#F0ECF0;'><th style='padding:8px 12px; text-align:left; font-size:12px; color:#555; text-transform:uppercase;'>Class</th><th style='padding:8px 12px; text-align:left; font-size:12px; color:#555; text-transform:uppercase;'>Day</th><th style='padding:8px 12px; text-align:left; font-size:12px; color:#555; text-transform:uppercase;'>Time</th></tr></thead><tbody>{$rows}</tbody></table>";
            }
            $processed = str_replace( '{class_list}', $class_html, $processed );
        }

        // Convert newlines to paragraphs (skip lines that are already HTML)
        $lines = explode( "\n", $processed );
        $html = '';
        foreach ( $lines as $line ) {
            $line = trim( $line );
            if ( empty( $line ) ) continue;
            if ( strpos( $line, '<table' ) !== false || strpos( $line, '<div' ) !== false ) {
                $html .= $line;
            } else {
                $html .= "<p>{$line}</p>";
            }
        }

        return $html;
    }
}
