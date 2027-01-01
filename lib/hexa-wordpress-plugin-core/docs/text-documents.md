# Text documents

Classes: `Hexa\PluginCore\KnowledgeSources\TextFile` and `Hexa\PluginCore\KnowledgeSources\GoogleDoc`

## Purpose

Read plain text a site owner keeps outside WordPress. Both return the document's `title` and its `text` in UTF-8, store nothing, and throw a `DomainException` whose message is written for the owner.

```php
use Hexa\PluginCore\KnowledgeSources\{GoogleDoc, TextFile};

$file = TextFile::from_upload( $_FILES['file'], 2 * MB_IN_BYTES ); // after the nonce and permission check
$doc  = GoogleDoc::read( $link );                                  // [ 'id', 'title', 'text' ]
echo GoogleDoc::link( $doc['id'] );                                // where a person opens it
```

## Text files

Only `.txt`. UTF-8, both kinds of UTF-16 with their mark, and the old Windows code page are converted. A file with zero bytes and no mark is refused as not being text.

## Google Docs

The link must be the address of a Google Doc: `https://docs.google.com/document/d/...`. The website asks Google for the text of that document ID and follows redirects only to Google's own document hosts, so no other address is ever requested. The document must be shared with "Anyone with the link" and allow viewers to download it. Google answers with the whole text or not at all; more than 2 MB is refused.

## Testing

`php tests/text-documents.php`.
