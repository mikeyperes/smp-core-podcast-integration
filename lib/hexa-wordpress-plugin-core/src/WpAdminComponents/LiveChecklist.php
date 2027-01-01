<?php

namespace Hexa\PluginCore\WpAdminComponents;

/**
 * A checklist that fills in while a job runs: every item by name under its group, each moving from waiting to
 * done, skipped or needing attention, with live counts that also filter the list and TaskRunner's progress bar on top.
 *
 * The host prints it once with `render()` and passes the server's answers to `HexaWpCoreLiveChecklist.create( root ).update()`.
 * It never decides that an item is finished: every state comes from the host.
 */
final class LiveChecklist {
    /** The states an item can be in, in the order their counts are shown. The words are defaults a host can replace. */
    public const STATES = [
        'done'    => 'Done',
        'pending' => 'Waiting',
        'running' => 'Working',
        'skipped' => 'Skipped',
        'error'   => 'Needs a look',
    ];

    /**
     * Print the list. A group without items shows its note instead, so nothing the owner expects is missing without a word.
     *
     * @param array{label?:string,words?:array<string,string>,groups:array<int,array{label:string,note?:string,items:array<int,array{id:string,title:string,state?:string,note?:string}>}>} $args
     */
    public static function render( array $args ): string {
        self::render_assets();
        $words  = array_merge( self::STATES, [ 'all' => 'All' ], (array) ( $args['words'] ?? [] ) );
        $groups = '';
        foreach ( $args['groups'] as $group ) {
            $groups .= self::group( $group, $words );
        }
        $chips = '';
        // An item is only at work for a moment, so it is counted with the waiting ones.
        foreach ( [ 'all', 'done', 'pending', 'skipped', 'error' ] as $state ) {
            $chips .= '<button type="button" class="hpc-runner-chip' . ( 'all' === $state ? ' is-active' : '' ) . '" aria-pressed="' . ( 'all' === $state ? 'true' : 'false' ) . '" data-hpc-checklist-show="' . esc_attr( $state ) . '">'
                . esc_html( $words[ $state ] ) . ' <span></span></button>';
        }

        return '<div class="hpc-runner-app hpc-checklist" data-hpc-checklist data-words="' . esc_attr( (string) wp_json_encode( $words ) ) . '">'
            . TaskRunner::progress()
            . '<div class="hpc-checklist-chips" role="group" aria-label="Show">' . $chips . '</div>'
            . '<div class="hpc-checklist-box" tabindex="0" role="region" aria-label="' . esc_attr( (string) ( $args['label'] ?? 'Checklist' ) ) . '">' . $groups . '</div></div>';
    }

    /**
     * Print one group: its name, a count the script keeps, and its items.
     *
     * @param array<string,mixed>  $group
     * @param array<string,string> $words
     */
    private static function group( array $group, array $words ): string {
        $rows = '';
        foreach ( $group['items'] as $item ) {
            $state = isset( self::STATES[ $item['state'] ?? '' ] ) ? $item['state'] : 'pending';
            $rows .= '<li data-id="' . esc_attr( $item['id'] ) . '" data-state="' . esc_attr( $state ) . '"><span class="hpc-checklist-text"><span class="hpc-checklist-title">' . esc_html( $item['title'] ) . '</span>'
                . '<span class="hpc-checklist-note">' . esc_html( (string) ( $item['note'] ?? '' ) ) . '</span></span>'
                . '<span class="hpc-checklist-state">' . esc_html( $words[ $state ] ) . '</span></li>';
        }

        return '<section class="hpc-checklist-group"><h4>' . esc_html( $group['label'] ) . '<span class="hpc-checklist-count"></span></h4>'
            . ( ! empty( $group['note'] ) ? '<p class="hpc-checklist-about">' . esc_html( $group['note'] ) . '</p>' : '' )
            . ( '' !== $rows ? '<ul>' . $rows . '</ul>' : '' ) . '</section>';
    }

    /** Print the styles and the script once per page, on top of TaskRunner's. */
    public static function render_assets(): void {
        static $rendered = false;
        if ( $rendered ) {
            return;
        }
        $rendered = true;
        TaskRunner::render_assets();
        ?>
        <style>
            .hpc-checklist{max-width:none}
            .hpc-checklist .hpc-runner-progress{border-radius:8px;box-shadow:none;margin:0 0 14px}
            .hpc-checklist .hpc-runner-progress-copy strong{font-size:14px}
            .hpc-checklist .hpc-runner-progress-copy span{font-size:13px;line-height:1.45;overflow:visible;white-space:normal}
            .hpc-checklist .hpc-runner-progress-pct{align-self:flex-start;font-size:14px}
            .hpc-checklist-chips{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 10px}
            .hpc-checklist .hpc-runner-chip{min-height:32px}
            .hpc-checklist .hpc-runner-chip span{color:var(--r-muted)}
            .hpc-checklist .hpc-runner-chip.is-active span{color:#e2e8f0}
            .hpc-checklist .hpc-runner-chip:focus-visible,.hpc-checklist-box:focus-visible{outline:2px solid var(--r-accent);outline-offset:2px}
            .hpc-checklist .hpc-runner-chip[hidden],.hpc-checklist-group[hidden],.hpc-checklist li[hidden]{display:none!important}
            .hpc-checklist-box{background:#fff;border:1px solid var(--r-line);border-radius:8px;max-height:440px;overflow:auto;overscroll-behavior:contain;position:relative}
            .hpc-checklist .hpc-checklist-group h4{align-items:baseline;background:#f1f5f9;border-bottom:1px solid var(--r-line);color:var(--r-ink);display:flex;flex-wrap:wrap;font-size:14px;font-weight:700;gap:2px 12px;justify-content:space-between;line-height:1.4;margin:0;padding:9px 14px;position:sticky;top:-1px;z-index:1}
            .hpc-checklist-count{color:var(--r-muted);font-size:13px;font-variant-numeric:tabular-nums;font-weight:600}
            .hpc-checklist-group.is-finished .hpc-checklist-count{color:var(--r-green)}
            .hpc-checklist .hpc-checklist-about{color:var(--r-muted);font-size:13px;line-height:1.5;margin:0;padding:10px 14px}
            .hpc-checklist ul{list-style:none;margin:0;padding:0}
            .hpc-checklist li{align-items:flex-start;border-bottom:1px solid #f1f5f9;display:flex;gap:10px;margin:0;padding:8px 14px}
            .hpc-checklist li:before{border:1.5px solid #94a3b8;border-radius:999px;box-sizing:border-box;content:"";flex:none;font-size:12px;font-weight:800;height:18px;line-height:15px;margin-top:1px;text-align:center;width:18px}
            .hpc-checklist li[data-state=running]{background:#f8fbff}
            .hpc-checklist li[data-state=running]:before{animation:hpc-runner-spin .8s linear infinite;border-color:var(--r-accent);border-right-color:transparent}
            .hpc-checklist li[data-state=done]:before{background:var(--r-green);border-color:var(--r-green);color:#fff;content:"\2713"}
            .hpc-checklist li[data-state=skipped]:before{background:#e2e8f0;border-color:#e2e8f0;color:#475569;content:"\2013"}
            .hpc-checklist li[data-state=error]:before{background:var(--r-red);border-color:var(--r-red);color:#fff;content:"!"}
            .hpc-checklist-text{flex:1;min-width:0}
            .hpc-checklist-title,.hpc-checklist-note{display:block;overflow-wrap:anywhere}
            .hpc-checklist-title{color:var(--r-ink);font-size:14px;line-height:1.4}
            .hpc-checklist li[data-state=pending] .hpc-checklist-title{color:var(--r-muted)}
            .hpc-checklist-note{color:var(--r-muted);font-size:12px;line-height:1.45}
            .hpc-checklist-note:empty{display:none}
            .hpc-checklist-state{color:var(--r-muted);flex:none;font-size:13px;font-weight:600;line-height:20px}
            .hpc-checklist li[data-state=done] .hpc-checklist-state{color:var(--r-green)}
            .hpc-checklist li[data-state=running] .hpc-checklist-state{color:var(--r-accent)}
            .hpc-checklist li[data-state=error] .hpc-checklist-state{color:var(--r-red)}
            @media(max-width:600px){.hpc-checklist li{padding:8px 10px}.hpc-checklist .hpc-checklist-group h4{padding:9px 10px}}
            @media(prefers-reduced-motion:reduce){.hpc-checklist li[data-state=running]:before{animation:none}}
        </style>
        <script>
        (function(){
            if(window.HexaWpCoreLiveChecklist)return;
            var made=new WeakMap(),finished=['done','skipped','error'];
            /* Tie the markup to its counts, filter and progress bar. Calling it again for the same element returns the same list. */
            function create(root){
                if(made.has(root))return made.get(root);
                var words=JSON.parse(root.dataset.words),box=root.querySelector('.hpc-checklist-box'),runner=window.HexaWpCoreTaskRunner.create(root),rows=new Map(),show='all',touched=0;
                root.querySelectorAll('li[data-id]').forEach(function(row){rows.set(row.dataset.id,row)});
                function number(n){return n.toLocaleString()}
                /* Count the states in one group, or in the whole list. */
                function count(items){
                    var n={all:0,done:0,pending:0,skipped:0,error:0};
                    items.forEach(function(row){n.all++;n[row.dataset.state==='running'?'pending':row.dataset.state]++});
                    return n;
                }
                /* A finished group says how its items ended; until then it says how far it is. */
                function sum(n){
                    if(!n.all)return '';
                    if(n.pending)return number(n.all-n.pending)+' / '+number(n.all);
                    return finished.filter(function(s){return n[s]}).map(function(s){return number(n[s])+' '+words[s].toLowerCase()}).join(', ');
                }
                /* Write every count, and hide the groups and filters that have nothing to show. */
                function refresh(){
                    var all=count(rows);
                    root.querySelectorAll('[data-hpc-checklist-show]').forEach(function(chip){
                        var state=chip.dataset.hpcChecklistShow;
                        chip.querySelector('span').textContent=number(all[state]);
                        chip.hidden=state!=='all'&&!all[state]&&state!==show;
                        chip.classList.toggle('is-active',state===show);chip.setAttribute('aria-pressed',String(state===show));
                    });
                    root.querySelectorAll('.hpc-checklist-group').forEach(function(group){
                        var items=group.querySelectorAll('li'),n=count(items),line=group.querySelector('.hpc-checklist-count'),text=sum(n);
                        if(line.textContent!==text)line.textContent=text;
                        group.classList.toggle('is-finished',n.all>0&&!n.pending&&!n.error);
                        group.hidden=show!=='all'&&!n[show];
                        if(show!=='all'||group.dataset.filtered){
                            group.dataset.filtered=show==='all'?'':'1';
                            items.forEach(function(row){row.hidden=show!=='all'&&(row.dataset.state==='running'?'pending':row.dataset.state)!==show});
                        }
                    });
                    return all;
                }
                /* Give one item its state and note. Returns whether the state changed. */
                function set(id,state,note){
                    var row=rows.get(id);if(!row)return false;
                    var changed=row.dataset.state!==state;
                    if(changed){row.dataset.state=state;row.querySelector('.hpc-checklist-state').textContent=words[state]||state}
                    var line=row.querySelector('.hpc-checklist-note');
                    if(note!==undefined&&line.textContent!==note)line.textContent=note;
                    return changed;
                }
                /* Keep the newest change in view, unless the owner is reading the list. */
                function follow(row){
                    if(!row||row.hidden||Date.now()-touched<8000)return;
                    var top=row.offsetTop-box.clientHeight/2;
                    box.scrollTo({top:Math.max(0,top),behavior:matchMedia('(prefers-reduced-motion:reduce)').matches?'auto':'smooth'});
                }
                ['wheel','pointerdown','touchstart','keydown'].forEach(function(name){box.addEventListener(name,function(){touched=Date.now()},{passive:true})});
                root.addEventListener('click',function(event){
                    var chip=event.target.closest('[data-hpc-checklist-show]');if(!chip)return;
                    show=chip.dataset.hpcChecklistShow;refresh();box.scrollTop=0;
                });
                var list={
                    runner:runner,
                    /* Apply {id:[state,note]}. An item the list does not know is ignored. Returns the counts. */
                    update:function(items){
                        var last=null;
                        Object.keys(items||{}).forEach(function(id){if(set(id,items[id][0],items[id][1]||'')&&items[id][0]!=='pending')last=rows.get(id)});
                        var all=refresh();follow(last);return all;
                    },
                    /* Mark the first waiting item as the one being worked on now. */
                    begin:function(){
                        for(var row of rows.values())if(row.dataset.state==='running')return;
                        for(row of rows.values())if(row.dataset.state==='pending'){set(row.dataset.id,'running');refresh();return}
                    },
                    /* Put an item that was being worked on back among the waiting ones. */
                    rest:function(){rows.forEach(function(row){if(row.dataset.state==='running')set(row.dataset.id,'pending')});refresh()},
                    /* Move the bar to the finished share, with the host's title and sentence. */
                    progress:function(title,text){var n=count(rows);runner.progress(n.all-n.pending,n.all,title,text);return n},
                    count:function(){return count(rows)}
                };
                refresh();made.set(root,list);return list;
            }
            window.HexaWpCoreLiveChecklist={create:create};
        })();
        </script>
        <?php
    }
}
