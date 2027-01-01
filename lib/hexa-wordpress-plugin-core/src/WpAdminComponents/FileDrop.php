<?php

namespace Hexa\PluginCore\WpAdminComponents;

/**
 * A place to drop or choose files on an admin screen, with one line per file that says what became of it.
 *
 * The browser refuses a wrong kind or size at once and names the reason; every file it accepts goes to the host in a
 * bubbling `hpc-files` event. The host uploads it, checks it again on the server and reports back per file.
 */
final class FileDrop {
    /**
     * Print the area, its file button and the empty list of results.
     *
     * @param array{id:string,label:string,button?:string,help?:string,extensions:array<int,string>,max_bytes:int,multiple?:bool} $args
     */
    public static function render( array $args ): string {
        self::render_assets();
        $id     = sanitize_html_class( $args['id'] );
        $help   = (string) ( $args['help'] ?? '' );
        $accept = implode( ',', array_map( static fn( string $extension ): string => '.' . $extension, $args['extensions'] ) );

        return '<div class="hpc-file-drop" data-hpc-file-drop data-extensions="' . esc_attr( implode( ',', $args['extensions'] ) ) . '" data-max="' . (int) $args['max_bytes'] . '">'
            . '<div class="hpc-file-drop-area"><strong>' . esc_html( $args['label'] ) . '</strong>'
            . ( '' !== $help ? '<span id="' . esc_attr( $id ) . '-help">' . esc_html( $help ) . '</span>' : '' )
            . '<input type="file" id="' . esc_attr( $id ) . '" accept="' . esc_attr( $accept ) . '"' . ( ! empty( $args['multiple'] ) ? ' multiple' : '' ) . ( '' !== $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '' ) . '>'
            . '<label for="' . esc_attr( $id ) . '" class="hpc-button secondary">' . esc_html( (string) ( $args['button'] ?? 'Choose files' ) ) . '</label></div>'
            . '<ul class="hpc-file-drop-list" role="status" data-hpc-file-list></ul></div>';
    }

    /** Print the styles and the script once per page. The listeners sit on the document, so a tab loaded later works too. */
    public static function render_assets(): void {
        static $rendered = false;
        if ( $rendered ) {
            return;
        }
        $rendered = true;
        CoreUi::render_assets();
        ?>
        <style>
            .hpc-file-drop-area{align-items:center;background:#f8fafc;border:1.5px dashed #94a3b8;border-radius:8px;color:#56657a;display:flex;flex-direction:column;font-size:13px;gap:6px;line-height:1.5;padding:22px 16px;position:relative;text-align:center}
            .hpc-file-drop-area strong{color:var(--hpc-ink,#172033);font-size:14px}
            .hpc-file-drop.is-over .hpc-file-drop-area{background:#eef3ff;border-color:var(--hpc-blue,#3157d5)}
            .hpc-file-drop input[type=file]{height:1px;opacity:0;overflow:hidden;position:absolute;width:1px}
            .hpc-file-drop label.hpc-button{margin-top:6px}
            .hpc-file-drop input[type=file]:focus-visible+label{outline:2px solid var(--hpc-blue,#3157d5);outline-offset:2px}
            .hpc-file-drop-list{display:grid;gap:6px;list-style:none;margin:10px 0 0;padding:0}
            .hpc-file-drop-list:empty{display:none}
            .hpc-file-drop-list li{border-left:4px solid #94a3b8;background:#f8fafc;border-radius:4px;font-size:13px;line-height:1.5;margin:0;overflow-wrap:anywhere;padding:8px 12px}
            .hpc-file-drop-list strong{display:block}
            .hpc-file-drop-list li.is-done{background:#edf9f1;border-color:var(--hpc-green,#16803c)}
            .hpc-file-drop-list li.is-error{background:#fff0f2;border-color:var(--hpc-red,#b42336)}
        </style>
        <script>
        (function(){
            if(window.HexaWpCoreFileDrop)return;
            /* Say on the file's own line what became of it: working, done or error. */
            function report(drop,name,state,message){
                var list=drop.querySelector('[data-hpc-file-list]'),line=Array.prototype.find.call(list.children,function(row){return row.dataset.file===name});
                if(!line){line=document.createElement('li');line.dataset.file=name;line.append(document.createElement('strong'),document.createElement('span'));line.firstChild.textContent=name;list.append(line)}
                line.className='is-'+state;line.lastChild.textContent=message;
            }
            /* Refuse a wrong kind, an empty file or one that is too large here, and hand the rest to the host. */
            function take(drop,files){
                var kinds=drop.dataset.extensions.split(','),max=Number(drop.dataset.max),good=[];
                Array.prototype.forEach.call(files,function(file){
                    var kind=file.name.indexOf('.')<0?'':file.name.split('.').pop().toLowerCase();
                    if(kinds.indexOf(kind)<0)return report(drop,file.name,'error','Not added. Only .'+kinds.join(', .')+' files can be used here.');
                    if(!file.size)return report(drop,file.name,'error','Not added. The file is empty.');
                    if(file.size>max)return report(drop,file.name,'error','Not added. The file is larger than '+Math.floor(max/1048576)+' MB.');
                    good.push(file);
                });
                if(good.length)drop.dispatchEvent(new CustomEvent('hpc-files',{bubbles:true,detail:{files:good}}));
            }
            function area(event){return event.target.closest&&event.target.closest('[data-hpc-file-drop]')}
            document.addEventListener('dragover',function(event){var drop=area(event);if(!drop)return;event.preventDefault();drop.classList.add('is-over')});
            document.addEventListener('dragleave',function(event){var drop=area(event);if(drop&&!drop.contains(event.relatedTarget))drop.classList.remove('is-over')});
            document.addEventListener('drop',function(event){var drop=area(event);if(!drop)return;event.preventDefault();drop.classList.remove('is-over');take(drop,event.dataTransfer.files)});
            document.addEventListener('change',function(event){var drop=event.target.type==='file'&&area(event);if(!drop)return;take(drop,event.target.files);event.target.value=''});
            window.HexaWpCoreFileDrop={report:report};
        })();
        </script>
        <?php
    }
}
