<?php
/**
 * WP-CLI commands for the setup wizard (Studio Sentry 1.20.0).
 *
 *   wp studio-sentry types
 *   wp studio-sentry setup --type=yoga --name="Lotus Flow Yoga" [--email=] [--phone=] [--address1=] [--address2=]
 *       [--city=] [--state=] [--zip=] [--hours=] [--season-start=Y-m-d] [--season-end=Y-m-d] [--palette=lagoon]
 *       [--heading-font=lora] [--body-font=inter] [--logo=<attachment id>] [--skip=samples,chrome] [--force]
 *   wp studio-sentry demo <dance|yoga|martial-arts|general> [--name=] [--force]
 *   wp studio-sentry remove-samples
 *   wp studio-sentry export [--file=<path>]   (2.4.3: Settings › Export)
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Setup_CLI {

    /**
     * List the studio types the setup can build.
     *
     * @subcommand types
     */
    public function types( $args, $assoc ) {
        $rows = [];
        foreach ( Sentry_Studio_Type::choices() as $k => $label ) {
            $p = Sentry_Studio_Type::preset( $k );
            list( $s, $e ) = Sentry_Setup::default_season( $k );
            $rows[] = [ 'type' => $k, 'label' => $label, 'classes' => count( (array) ( $p['classes'] ?? [] ) ), 'palette' => $p['palette'] ?? '', 'season' => "$s to $e", 'demo studio' => $p['demo']['studio_name'] ?? '' ];
        }
        WP_CLI\Utils\format_items( 'table', $rows, [ 'type', 'label', 'classes', 'palette', 'season', 'demo studio' ] );
    }

    /**
     * Build the studio site from a studio type (the same as Studio Sentry › Setup).
     *
     * ## OPTIONS
     *
     * --type=<type>
     * : dance, yoga, martial-arts or general.
     *
     * --name=<name>
     * : Studio name.
     *
     * [--email=<email>]
     * : Studio email.
     *
     * [--phone=<phone>]
     * : Studio phone.
     *
     * [--address1=<street>]
     * : Street address.
     *
     * [--address2=<line2>]
     * : Second address line.
     *
     * [--city=<city>]
     * : City.
     *
     * [--state=<state>]
     * : State.
     *
     * [--zip=<zip>]
     * : Zip code.
     *
     * [--hours=<hours>]
     * : Opening hours; use \n for a new line.
     *
     * [--season-start=<date>]
     * : Y-m-d. Default: the type's usual season.
     *
     * [--season-end=<date>]
     * : Y-m-d. Default: the type's usual season.
     *
     * [--palette=<palette>]
     * : purple, lagoon, dojo, rose or midnight. Default: the type's.
     *
     * [--heading-font=<font>]
     * : Heading font key (see Pages › Brand).
     *
     * [--body-font=<font>]
     * : Body font key.
     *
     * [--logo=<attachment-id>]
     * : Attachment ID of the logo.
     *
     * [--skip=<steps>]
     * : Comma-separated: samples, pages, homepage, brand, chrome, docs.
     *
     * [--force]
     * : Replace what an earlier setup made or the studio changed.
     *
     * ## EXAMPLES
     *
     *     wp studio-sentry setup --type=yoga --name="Lotus Flow Yoga" --email=hello@example.com
     */
    public function setup( $args, $assoc ) {
        $map = [ 'name' => 'studio_name', 'email' => 'studio_email', 'phone' => 'studio_phone', 'address1' => 'studio_address1', 'address2' => 'studio_address2',
                 'city' => 'studio_city', 'state' => 'studio_state', 'zip' => 'studio_zip', 'season-start' => 'season_start', 'season-end' => 'season_end',
                 'palette' => 'palette', 'heading-font' => 'heading_font', 'body-font' => 'body_font', 'logo' => 'logo_id', 'type' => 'type' ];
        $in = [];
        foreach ( $map as $flag => $key ) if ( isset( $assoc[ $flag ] ) ) $in[ $key ] = $assoc[ $flag ];
        if ( isset( $assoc['hours'] ) ) $in['studio_hours'] = str_replace( '\n', "\n", $assoc['hours'] );
        $this->go( $in, $assoc );
    }

    /**
     * Build a demo site for a studio type with the type's made-up studio details (for yoga.studiosentry.com and the like).
     *
     * ## OPTIONS
     *
     * <type>
     * : dance, yoga, martial-arts or general.
     *
     * [--name=<name>]
     * : Studio name instead of the type's demo name.
     *
     * [--skip=<steps>]
     * : Comma-separated: samples, pages, homepage, brand, chrome, docs.
     *
     * [--force]
     * : Replace what an earlier setup made or the studio changed.
     *
     * ## EXAMPLES
     *
     *     wp studio-sentry demo martial-arts
     */
    public function demo( $args, $assoc ) {
        $type = Sentry_Studio_Type::clean( $args[0] ?? '' );
        $p = $type ? Sentry_Studio_Type::preset( $type ) : null;
        if ( ! $p ) WP_CLI::error( 'Unknown type. Run: wp studio-sentry types' );
        $in = (array) ( $p['demo'] ?? [] );
        $in['type'] = $type;
        if ( isset( $assoc['name'] ) ) $in['studio_name'] = $assoc['name'];
        $this->go( $in, $assoc );
    }

    /**
     * Delete the sample classes, sample instructors and other sample records the setup added.
     *
     * @subcommand remove-samples
     */
    public function remove_samples( $args, $assoc ) {
        $o = Sentry_Setup::remove_samples();
        WP_CLI::success( 'Deleted ' . Sentry_Setup::sample_text( array_diff_key( $o, [ 'kept' => 1 ] ) ) . '.' . ( $o['kept'] ? ' Kept (have sign-ups): ' . implode( ', ', $o['kept'] ) : '' ) );
    }

    private function go( $in, $assoc ) {
        if ( isset( $assoc['skip'] ) ) {
            $skip = array_map( 'trim', explode( ',', $assoc['skip'] ) );
            $in['steps'] = array_values( array_diff( array_keys( Sentry_Setup::STEPS ), $skip ) );
        }
        $in['force'] = ! empty( $assoc['force'] );
        $r = Sentry_Setup::run( $in );
        if ( ! $r['ok'] ) WP_CLI::error( $r['error'] );
        foreach ( $r['done'] as $m ) WP_CLI::log( '  done: ' . $m );
        foreach ( $r['skipped'] as $m ) WP_CLI::log( '  kept: ' . $m );
        WP_CLI::success( 'Site built: ' . home_url( '/' ) );
    }

    /**
     * Export this studio's Studio Sentry information to one file (the same as Settings › Export).
     *
     * ## OPTIONS
     *
     * [--file=<path>]
     * : Where to write it. Default: studio-sentry-export-<host>-<date>.json.gz in the current folder.
     *
     * @subcommand export
     */
    public function export( $args, $assoc ) {
        $host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
        $file = $assoc['file'] ?? ( 'studio-sentry-export-' . sanitize_file_name( $host ) . '-' . gmdate( 'Ymd-His' ) . '.json.gz' );
        $n = Sentry_Export::write( $file );
        $n ? WP_CLI::success( sprintf( '%s (%s). It holds families\' personal information: keep it private and delete it after the move.', $file, size_format( $n ) ) ) : WP_CLI::error( 'Could not write ' . $file );
    }
}

WP_CLI::add_command( 'studio-sentry', 'Sentry_Setup_CLI' );
