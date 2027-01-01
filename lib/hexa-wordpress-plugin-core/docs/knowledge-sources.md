# Public knowledge sources

Register Hexa\PluginCore\KnowledgeSources\KnowledgeSources with CoreBootstrap.
Hosts supply a type-to-ID-list map through hexa_knowledge_sources. Custom types
can opt in all public records with true. Posts and pages always require explicit
IDs. Private, draft, password-protected and unselected posts are excluded.
The module makes no remote requests and registers no public API. The folder also holds the
readers for uploaded text files and public Google Docs: see [text documents](text-documents.md).
The `text` of a document is one flat line; for the same page with its headings and lists, see
[structured text](structured-text.md).

```php
use Hexa\PluginCore\KnowledgeSources\KnowledgeSources;
foreach (array_keys(KnowledgeSources::sources()) as $type) {
    for ($page = 1; ; ++$page) {
        $items = KnowledgeSources::items($type, $page, 50);
        foreach ($items as $item) {
            // Read id, type, title, text, url, modified_gmt (ISO 8601 UTC).
        }
        if (count($items) < 50) break;
    }
}
```

Pages start at 1 and are capped at 100 items per type, in ascending ID order.
Omitting the type returns that page from each type. No shortcodes execute.
Use the hexa_knowledge_source_url filter only for a trusted public destination.
The hexa_knowledge_source_changed action passes four arguments, event (publish,
change or delete), numeric ID, post type and document. Delete passes null and
includes unpublishing and password protection. Trashing then permanently
deleting emits one removal. Re-list after changing the selection, taxonomy or
URL settings. Events represent WordPress post saves and deletes, not arbitrary
option writes. Verify with the host integration test using temporary posts.
