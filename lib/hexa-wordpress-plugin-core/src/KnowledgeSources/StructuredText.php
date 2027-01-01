<?php
/** Turn page markup into plain text that keeps the page's structure. */
namespace Hexa\PluginCore\KnowledgeSources;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Writes each heading on its own line behind one to six "#", each paragraph on one line with a blank line between, and
 * each list item or table row on its own line behind "- ". Menus, forms, buttons and other furniture of the page stay out.
 */
final class StructuredText {
    /** Elements that hold nothing to read, or only furniture. An aside stays: inside a page's own content it is a note, not the sidebar. */
    private const DROPPED = [ 'script', 'style', 'noscript', 'template', 'head', 'svg', 'iframe', 'form', 'select', 'input', 'textarea', 'nav', 'footer', 'audio', 'video', 'canvas', 'object', 'map' ];
    private const DROPPED_ROLES = [ 'navigation', 'search', 'banner', 'contentinfo' ];
    /** Elements that start a new line. Every other one is part of the sentence it stands in. */
    private const BLOCKS = [ 'address', 'article', 'aside', 'blockquote', 'body', 'caption', 'center', 'dd', 'details', 'div', 'dl', 'dt', 'fieldset', 'figcaption', 'figure', 'footer', 'header', 'hr', 'legend', 'main', 'ol', 'p', 'pre', 'section', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'ul' ];
    /** Names of the folding panels and tabs page builders draw without a heading element. Their title is often the question itself. */
    private const TITLES = '~(?:^|\s)(?:elementor-(?:tab|accordion|toggle)-title|e-n-(?:tab|accordion-item)-title)(?:\s|$)~';
    private const FURNITURE = '~breadcrumb|(?:^|\s)(?:screen-reader-text|sidebar|widget-area|sharedaddy)(?:\s|$)~i';
    private const BUTTONS = '~(?:^|\s)(?:elementor-button|e-button-base|wp-block-button__link|wp-element-button|button|btn)(?:\s|$)~';
    /** A longer line that comes back word for word is the same block drawn again for another screen size. */
    private const REPEATED = 40;

    /** @var array<int,array{0:string,1:string}> Each line's mark and text, in the order of the page. */
    private array $lines = [];
    private string $line = '';
    private string $mark = '';
    private bool $broke = false;
    /** @var array<string,true> */
    private array $seen = [];

    /** Read markup and return its text. */
    public static function from_html( string $html ): string {
        if ( '' === trim( $html ) ) {
            return '';
        }
        $page = new DOMDocument();
        $before = libxml_use_internal_errors( true );
        $page->loadHTML( '<?xml encoding="utf-8"?><body>' . mb_scrub( $html, 'UTF-8' ) . '</body>' );
        libxml_clear_errors();
        libxml_use_internal_errors( $before );
        $text = new self();
        $text->walk( $page );
        $text->flush();

        return $text->written();
    }

    /** Go through everything inside a node in the order it is read. */
    private function walk( DOMNode $node ): void {
        foreach ( $node->childNodes as $child ) {
            if ( XML_TEXT_NODE === $child->nodeType || XML_CDATA_SECTION_NODE === $child->nodeType ) {
                $this->line .= $child->nodeValue;
                $this->broke = $this->broke && '' === trim( $child->nodeValue );
            } elseif ( $child instanceof DOMElement && ! self::dropped( $child ) ) {
                $this->element( $child );
            } elseif ( ! $child instanceof DOMElement && $child->hasChildNodes() ) {
                $this->walk( $child );
            }
        }
    }

    /** Give one element its line, or let it run on in the line it stands in. */
    private function element( DOMElement $element ): void {
        $name = strtolower( $element->nodeName );
        if ( 'br' === $name ) {
            // One break stays inside the paragraph; two in a row are how older pages start the next one.
            $this->broke ? $this->flush() : $this->line .= ' ';
            $this->broke = ! $this->broke;
        } elseif ( preg_match( '/^h([1-6])$/', $name, $match ) ) {
            $this->heading( $element, (int) $match[1] );
        } elseif ( 'summary' === $name || preg_match( self::TITLES, $element->getAttribute( 'class' ) ) ) {
            $this->heading( $element, 3 );
        } elseif ( 'li' === $name ) {
            $this->block( $element, '- ' );
        } elseif ( 'table' === $name && ! self::holds( $element, [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'table' ] ) ) {
            $this->table( $element );
        } elseif ( in_array( $name, self::BLOCKS, true ) ) {
            $this->block( $element );
        } else {
            $this->walk( $element );
        }
    }

    /** Write an element on a line of its own. A block inside a list item keeps the item's mark until something is written. */
    private function block( DOMElement $element, string $mark = '' ): void {
        $this->flush();
        $outer = $this->mark;
        $this->mark = $mark ?: $outer;
        $this->walk( $element );
        $this->flush();
        // What was written inside has used the outer mark up.
        $this->mark = '' === $mark ? $this->mark : '';
    }

    /** Write a heading on one line, whatever it is built from. */
    private function heading( DOMElement $element, int $level ): void {
        $this->flush();
        $this->add( str_repeat( '#', $level ) . ' ', self::inline( $element ) );
        $this->mark = '';
    }

    /** Write each row as one item. With three columns or more, the head names each cell, so a row still makes sense on its own. */
    private function table( DOMElement $table ): void {
        $this->flush();
        $heads = [];
        foreach ( $table->getElementsByTagName( 'tr' ) as $number => $row ) {
            $cells = $names = [];
            foreach ( $row->childNodes as $cell ) {
                if ( $cell instanceof DOMElement ) {
                    $cells[] = self::inline( $cell );
                    $names[] = 'th' === strtolower( $cell->nodeName );
                }
            }
            if ( 0 === $number && $names && ! in_array( false, $names, true ) ) {
                $heads = $cells;
                continue;
            }
            $pair = 2 === count( $cells ) && '' !== $cells[0] && '' !== $cells[1];
            foreach ( count( $cells ) > 2 && count( $cells ) === count( $heads ) ? $heads : [] as $i => $head ) {
                $cells[ $i ] = '' !== $head && '' !== $cells[ $i ] ? $head . ': ' . $cells[ $i ] : $cells[ $i ];
            }
            $this->add( '- ', $pair ? rtrim( $cells[0], ': ' ) . ': ' . $cells[1] : implode( ' | ', array_filter( $cells, 'strlen' ) ) );
        }
    }

    /** Read an element as one line. */
    private static function inline( DOMElement $element ): string {
        $text = new self();
        $text->walk( $element );
        $text->flush();

        return implode( ' ', array_column( $text->lines, 1 ) );
    }

    /** End the current line. */
    private function flush(): void {
        $line = $this->line;
        $this->line = '';
        $this->broke = false;
        if ( $this->add( $this->mark, $line ) ) {
            $this->mark = '';
        }
    }

    /**
     * Keep a line that says something and was not said before. Return whether there was anything in it.
     * A space after "<" keeps the words behind it where the reader of this text removes everything that looks like a tag.
     */
    private function add( string $mark, string $text ): bool {
        $text = trim( (string) preg_replace( [ '/[\x{00AD}\x{200B}\x{FEFF}]+/u', '/[\s\x{00A0}]+/u', '/<(?=\S)/u' ], [ '', ' ', '< ' ], $text ) );
        // A lone arrow, bullet or icon is no text, and neither is the number of a step drawn beside its title.
        if ( ! preg_match( '/[\pL\pN]/u', $text ) || ( '' === $mark && preg_match( '/^\d{1,2}$/', $text ) ) ) {
            return false;
        }
        if ( '#' === ( $mark[0] ?? '' ) || mb_strlen( $text ) < self::REPEATED || ! isset( $this->seen[ $text ] ) ) {
            $this->lines[] = [ $mark, $text ];
        }
        $this->seen[ $text ] = true;

        return true;
    }

    /** Join the lines: list items stand together, everything else has a blank line around it. */
    private function written(): string {
        $count = array_count_values( array_map( static fn( array $line ): string => '#' === ( $line[0][0] ?? '' ) ? $line[1] : '', $this->lines ) );
        $text = '';
        $last = '';
        foreach ( $this->lines as $i => [ $mark, $line ] ) {
            $heading = '#' === ( $mark[0] ?? '' );
            // Tabs are drawn twice, first as a row of titles. A title that comes back with its text needs no empty one.
            if ( $heading && $count[ $line ] > 1 && '#' === ( $this->lines[ $i + 1 ][0][0] ?? '#' ) ) {
                $count[ $line ]--;
                continue;
            }
            $text .= ( '' === $text ? '' : ( '- ' === $mark && '- ' === $last ? "\n" : "\n\n" ) ) . $mark . $line;
            $last = $mark;
        }

        return $text;
    }

    /** Tell whether an element is furniture of the page rather than something to read. */
    private static function dropped( DOMElement $element ): bool {
        $name = strtolower( $element->nodeName );
        $class = $element->getAttribute( 'class' );
        if ( in_array( $name, self::DROPPED, true ) ) {
            // The footer of a quote names who said it.
            return 'footer' !== $name || ! in_array( strtolower( $element->parentNode->nodeName ?? '' ), [ 'blockquote', 'figure' ], true );
        }
        if ( in_array( $element->getAttribute( 'role' ), self::DROPPED_ROLES, true ) || preg_match( self::FURNITURE, $class ) ) {
            return true;
        }
        $button = 'button' === $name || ( in_array( $name, [ 'a', 'span', 'div' ], true ) && preg_match( self::BUTTONS, $class ) );

        // A button says what to press, not what is true, unless it shows a phone number or an email address.
        return $button && ! preg_match( self::TITLES, $class ) && ! self::holds( $element, [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p' ] )
            && ! preg_match( '/\S@\S|(?:\d[\s().+-]*){7,}/', $element->textContent );
    }

    /** Tell whether an element holds one of these somewhere inside. */
    private static function holds( DOMElement $element, array $names ): bool {
        foreach ( $names as $name ) {
            if ( $element->getElementsByTagName( $name )->length ) {
                return true;
            }
        }

        return false;
    }
}
