<?php

namespace Hexa\PluginCore\KnowledgeSources;

/** Read an uploaded .txt file as clean UTF-8 text. Nothing is stored and no other kind of file is accepted. */
final class TextFile {
    /** The one kind of file this reads. */
    public const EXTENSION = 'txt';

    /**
     * Read one entry of `$_FILES`. The host checks the nonce and the permission first.
     *
     * @param array<string,mixed> $file
     * @return array{title:string,text:string}
     * @throws \DomainException With a plain reason when the file cannot be used.
     */
    public static function from_upload( array $file, int $max_bytes ): array {
        $error = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
        if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ) {
            throw new \DomainException( 'The file is larger than this website accepts.' );
        }
        if ( UPLOAD_ERR_OK !== $error || ! is_uploaded_file( (string) ( $file['tmp_name'] ?? '' ) ) ) {
            throw new \DomainException( 'The file did not arrive. Try again.' );
        }

        return self::read( (string) $file['tmp_name'], (string) ( $file['name'] ?? '' ), $max_bytes );
    }

    /**
     * Read a file by its path; `$name` is the name its owner gave it.
     *
     * @return array{title:string,text:string}
     * @throws \DomainException With a plain reason when the file cannot be used.
     */
    public static function read( string $path, string $name, int $max_bytes ): array {
        if ( self::EXTENSION !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
            throw new \DomainException( 'Only .txt files can be used here.' );
        }
        if ( (int) filesize( $path ) > $max_bytes ) {
            throw new \DomainException( 'The file is larger than ' . (int) floor( $max_bytes / 1048576 ) . ' MB.' );
        }
        $text = self::decode( (string) file_get_contents( $path ) );
        if ( '' === trim( $text ) ) {
            throw new \DomainException( 'The file has no text in it.' );
        }

        return [ 'title' => trim( pathinfo( $name, PATHINFO_FILENAME ) ), 'text' => $text ];
    }

    /**
     * Turn the file's bytes into UTF-8.
     *
     * Notepad saves as UTF-8, UTF-16 or the old Windows code page; the first two say so with a mark at the start.
     *
     * @throws \DomainException When the bytes are not text.
     */
    public static function decode( string $bytes ): string {
        foreach ( [ "\xEF\xBB\xBF" => 'UTF-8', "\xFF\xFE" => 'UTF-16LE', "\xFE\xFF" => 'UTF-16BE' ] as $mark => $encoding ) {
            if ( 0 === strncmp( $bytes, $mark, strlen( $mark ) ) ) {
                $text = substr( $bytes, strlen( $mark ) );
                return 'UTF-8' === $encoding ? $text : (string) mb_convert_encoding( $text, 'UTF-8', $encoding );
            }
        }
        // A zero byte never occurs in text without such a mark, so this is a picture or a document under a wrong name.
        if ( false !== strpos( $bytes, "\0" ) ) {
            throw new \DomainException( 'This is not a plain text file, even though its name ends in .txt.' );
        }

        return mb_check_encoding( $bytes, 'UTF-8' ) ? $bytes : (string) mb_convert_encoding( $bytes, 'UTF-8', 'Windows-1252' );
    }
}
