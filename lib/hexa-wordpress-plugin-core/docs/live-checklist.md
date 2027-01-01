# Live checklist

Class: `Hexa\PluginCore\WpAdminComponents\LiveChecklist`

## Purpose

Shows a job item by item while it runs: every item by name under its group, each moving from waiting to done, skipped or needing attention. The counts on top filter the list. Use it with [TaskRunner](task-runner.md), whose progress bar it draws.

```php
use Hexa\PluginCore\WpAdminComponents\LiveChecklist;

echo LiveChecklist::render( [
    'label'  => 'Website content',           // read by screen readers
    'words'  => [ 'done' => 'Added' ],       // optional, replaces a state's word
    'groups' => [
        [ 'label' => 'Pages', 'items' => [
            [ 'id' => 'page:12', 'title' => 'About us', 'state' => 'pending', 'note' => '' ],
        ] ],
        [ 'label' => 'Places', 'note' => 'Left out: none has text to read.', 'items' => [] ],
    ],
] );
```

## States

| State | Default word | Meaning |
| --- | --- | --- |
| `pending` | Waiting | Not handled yet |
| `running` | Working | Being handled now; counted with the waiting items |
| `done` | Done | Finished |
| `skipped` | Skipped | Finished without a result; the note says why |
| `error` | Needs a look | A person has to decide; the note says why |

An unknown state is shown as waiting, never as done.

## In the browser

```js
const list = window.HexaWpCoreLiveChecklist.create(root); // the element with data-hpc-checklist
list.begin();                                             // the first waiting item is being worked on
const counts = list.update({'page:12':['done','Read today at 2:05 pm']}); // {all, done, pending, skipped, error}
list.progress('Adding your website','1 of 46.');          // the bar follows the finished items
list.rest();                                              // paused: nothing is being worked on
```

The list scrolls to the newest change, unless its reader touched it in the last eight seconds. Calling `create()` again for the same element returns the same list.

## Host responsibilities

Run the job, decide every state from a real answer, and write the title, the notes and the final message. Assets are printed with the first `render()`. When the list arrives in an AJAX reply, call `LiveChecklist::render_assets()` while the page itself is printed.

## Testing

`php tests/live-checklist.php`.
