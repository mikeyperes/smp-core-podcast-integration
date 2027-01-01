# File drop area

Class: `Hexa\PluginCore\WpAdminComponents\FileDrop`

## Purpose

Lets an administrator drop or choose files, and says per file what became of it.

```php
use Hexa\PluginCore\WpAdminComponents\FileDrop;

echo FileDrop::render( [
    'id'         => 'my-files',
    'label'      => 'Drop .txt files here',
    'help'       => 'Up to 2 MB each.',
    'extensions' => [ 'txt' ],
    'max_bytes'  => 2097152,
    'multiple'   => true,
] );
```

## In the browser

A file of another kind, an empty one or one over the limit is refused on its own line. The others arrive together:

```js
document.addEventListener('hpc-files', async event => {
    for (const file of event.detail.files) {
        window.HexaWpCoreFileDrop.report(event.target, file.name, 'working', 'Reading the file.');
        const reply = await upload(file); // the host's own guarded action
        window.HexaWpCoreFileDrop.report(event.target, file.name, reply.ok ? 'done' : 'error', reply.message);
    }
});
```

## Host responsibilities

Check the nonce, the permission, the kind and the size again on the server. For text files use [TextFile](text-documents.md).

## Testing

`php tests/live-checklist.php`.
