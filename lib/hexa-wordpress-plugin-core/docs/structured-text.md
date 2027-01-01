# Structured text of a page

Classes: `Hexa\PluginCore\KnowledgeSources\VisitorContent` and `Hexa\PluginCore\KnowledgeSources\StructuredText`

```php
use Hexa\PluginCore\KnowledgeSources\{StructuredText, VisitorContent};
$text = StructuredText::from_html( VisitorContent::html( get_post( $item['id'] ) ) );
```

`$item` comes from `KnowledgeSources::items()` or `::document()`, which decide whether the post is public. These two
classes do not check that again.

## What is read

- A page built with Elementor is drawn by Elementor for a signed-out visitor. Elementor's own cache is neither read nor
  written meanwhile, WordPress answers that this is no admin request, and the previous user and post are restored. If a widget breaks, the text stored with the post is read.
- Any other post is read from its stored content, with its published synced patterns in place.
- Shortcodes never run, and what they enclose is left out: one that sends signed-out visitors away would end the job.

## What is written

```text
## Opening hours

We are open on Tuesday from 9 to 5.

## Prices

- One visit: $25
- Ten visits: $200
```

- A heading has one to six `#` for its level. The title of a folding panel or a tab counts as level 3.
- A paragraph is one line with a blank line around it. A single line break inside it becomes a space.
- List items of every kind start with `- `. So does a table row: two cells read `name: value`; with three or more, the
  head names each cell.
- Left out: menus, breadcrumbs, forms, footers, scripts, frames, lists of other posts, and buttons that show no phone number
  or email address. An `aside` stays, because inside a page's own content it is a note.
- A line of 40 characters or more that comes back word for word is written once: builders draw a block again for phones.
- A `<` in the text gets a space after it, so a service that removes tags keeps the words behind it.

Test: `php tests/structured-text.php`. It uses fixed markup and a stand-in for Elementor.
