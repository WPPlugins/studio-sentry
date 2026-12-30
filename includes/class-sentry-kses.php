<?php
/**
 * Allowed HTML for Studio Sentry's own markup (2.3.2), for wp_kses() where markup built by a helper is printed:
 * post HTML plus the form controls (inputs, selects, small admin forms with a nonce) and the inline SVG icons
 * Studio Sentry draws. Call sites use wp_kses( $html, Sentry_Kses::allowed() ) so the escaping happens on output.
 *
 * @package StudioSentry
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Kses {

    /** @return array Tags and attributes for wp_kses(). */
    public static function allowed() {
        static $allowed = null;
        if ( $allowed !== null ) {
            return $allowed;
        }
        $common = array_fill_keys( [ 'class', 'id', 'style', 'title', 'role', 'tabindex', 'hidden', 'data-*',
            'aria-label', 'aria-hidden', 'aria-describedby', 'aria-labelledby', 'aria-expanded', 'aria-controls',
            'aria-current', 'aria-live' ], true );
        $tags = [
            'form'     => [ 'action', 'method', 'enctype', 'target', 'novalidate' ],
            'input'    => [ 'type', 'name', 'value', 'checked', 'disabled', 'readonly', 'placeholder', 'min', 'max', 'step',
                            'size', 'maxlength', 'autocomplete', 'required', 'multiple', 'pattern', 'accept', 'list' ],
            'select'   => [ 'name', 'multiple', 'disabled', 'required', 'size' ],
            'option'   => [ 'value', 'selected', 'disabled', 'label' ],
            'optgroup' => [ 'label', 'disabled' ],
            'textarea' => [ 'name', 'rows', 'cols', 'placeholder', 'disabled', 'readonly', 'required', 'maxlength' ],
            'button'   => [ 'type', 'name', 'value', 'disabled', 'form' ],
            'label'    => [ 'for' ],
            'svg'      => [ 'viewbox', 'width', 'height', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin',
                            'xmlns', 'focusable', 'preserveaspectratio' ],
            'path'     => [ 'd', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'fill-rule', 'clip-rule', 'opacity' ],
            'circle'   => [ 'cx', 'cy', 'r', 'fill', 'stroke', 'stroke-width' ],
            'rect'     => [ 'x', 'y', 'width', 'height', 'rx', 'ry', 'fill', 'stroke', 'stroke-width' ],
            'g'        => [ 'fill', 'stroke', 'stroke-width', 'transform' ],
            'line'     => [ 'x1', 'y1', 'x2', 'y2', 'stroke', 'stroke-width', 'stroke-linecap' ],
            'polyline' => [ 'points', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin' ],
            'polygon'  => [ 'points', 'fill', 'stroke', 'stroke-width' ],
        ];
        $allowed = wp_kses_allowed_html( 'post' );
        foreach ( $tags as $tag => $attrs ) {
            $allowed[ $tag ] = array_merge( $allowed[ $tag ] ?? [], $common, array_fill_keys( $attrs, true ) );
        }
        // Studio Sentry's own markup also uses these attributes on ordinary tags (help tips, badges, rows).
        foreach ( [ 'div', 'span', 'p', 'a', 'small', 'strong', 'b', 'em', 'i', 'code', 'br', 'img', 'table', 'tr', 'td', 'th', 'details', 'summary', 'ul', 'li', 'h2', 'h3', 'h4' ] as $tag ) {
            $allowed[ $tag ] = array_merge( $allowed[ $tag ] ?? [], $common );
        }
        $allowed['a'] = array_merge( $allowed['a'], [ 'href' => true, 'target' => true, 'rel' => true ] );
        return $allowed;
    }
}
