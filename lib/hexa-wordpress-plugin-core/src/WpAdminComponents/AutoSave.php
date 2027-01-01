<?php

namespace Hexa\PluginCore\WpAdminComponents;

use Hexa\PluginCore\WpAdminAjax\AjaxClient;

/**
 * Settings that save themselves: no Save button, every change is stored when it is made and confirmed beside it.
 *
 * The host marks each setting with `AutoSave::UNIT` and calls `HexaWpCoreAutoSave.attach( form, options )`. Only the changed
 * setting is sent, one request at a time, so quick changes never overtake each other. A refused change stays on the screen
 * with the reason. On the server the host merges the posted part into what is stored, inside `WpAdminAjax\SaveLock`.
 */
final class AutoSave {
    /** The attribute that makes an element one setting: everything named inside it is saved together. The outermost one counts. */
    public const UNIT = 'data-hpc-autosave-unit';
    /** Optional: where inside a setting its confirmation goes. Without it, it goes at the end. */
    public const LINE = 'data-hpc-autosave-line';

    /** Print the styles and the script once per page. */
    public static function render_assets(): void {
        static $rendered = false;
        if ( $rendered ) {
            return;
        }
        $rendered = true;
        AjaxClient::render_assets();
        AdminLoader::render_assets();
        ?>
        <style>
            [data-hpc-autosave-unit]{position:relative}
            .hpc-autosave{display:flex;flex-wrap:wrap;align-items:center;gap:4px 8px;margin:8px 0 0;font-size:13px;line-height:1.45;color:#3a465a}
            .hpc-autosave[data-state=""]{display:none}
            /* A short word goes in the space under the setting, so nothing below it moves. A reason needs its own lines. */
            .hpc-autosave:is([data-state=saving],[data-state=saved]){position:absolute;inset-inline-start:0;top:100%;z-index:1;margin:0;font-size:12px;line-height:18px;white-space:nowrap;pointer-events:none}
            [data-hpc-autosave-line] .hpc-autosave{position:static;margin:0;font-size:13px}
            .hpc-autosave[data-state=saved]{color:var(--hpc-green,#16803c);font-weight:600}
            .hpc-autosave[data-state=waiting]{color:#56657a}
            .hpc-autosave:is([data-state=warning],[data-state=error]){padding:8px 12px;border-left:4px solid #d99a00;border-radius:4px;background:#fff8e8;color:#253650}
            .hpc-autosave[data-state=error]{border-left-color:var(--hpc-red,#b42336);background:#fff0f2}
            .hpc-autosave-mark{flex:none;--hexa-loader-size:14px;--hexa-loader-line:2px;--hexa-loader-color:var(--hpc-blue,#3157d5)}
            .hpc-autosave-mark:empty,.hpc-autosave>button[hidden]{display:none}
            .hpc-autosave-text{min-width:0;overflow-wrap:anywhere}
            .hpc-autosave>button{padding:2px 0;border:0;background:none;color:var(--hpc-blue,#3157d5);font-size:13px;font-weight:600;text-decoration:underline;cursor:pointer}
        </style>
        <script>
        (function(){
            if(window.HexaWpCoreAutoSave)return;
            var SHOWN=6000,SMALL=50000,OLD='This page was open for too long. Copy what you typed, reload the page and make the change again.';
            /* Fields that are typed in; every other one has its final value the moment it changes. */
            function typed(field){return field.matches('textarea,input:not([type=radio]):not([type=checkbox])')}
            /* Read a setting's named fields. A switched-off box is sent as empty, so the server can tell off from not sent. */
            function values(unit){
                var pairs=[];
                unit.querySelectorAll('[name]').forEach(function(field){
                    if(field.disabled||field.type==='file'||(field.type==='radio'&&!field.checked))return;
                    pairs.push([field.name,field.type==='checkbox'&&!field.checked?'':field.value]);
                });
                return pairs;
            }
            /**
             * Save every change inside `root`. Options:
             * url and fields: where to post and what goes with every save (action, nonce, section). ready(unit): true to save,
             * a sentence to wait with that sentence shown, false to do nothing. saved(result,unit): called with the server's
             * answer {tone,message}. unit: the selector of one setting. pause: how long typing must rest, in milliseconds.
             */
            function attach(root,options){
                var o=Object.assign({url:window.ajaxurl,fields:{},unit:'[data-hpc-autosave-unit]',pause:1200,ready:function(){return true},saved:function(){}},options);
                var known=new Map(),queue=new Set(),busy=null,stop=new AbortController();
                /* Find the setting an element belongs to: the outermost marked one, so a group is saved as a whole. */
                function unitOf(element){var found=null;for(var at=element;at&&root.contains(at);at=at.parentElement)if(at.matches(o.unit))found=at;return found}
                function read(unit){return JSON.stringify(values(unit))}
                /* What the server has, or gets with the request under way. A setting first seen now is taken as saved. */
                function about(unit){if(!known.has(unit))known.set(unit,{stored:read(unit),latest:read(unit),state:''});return known.get(unit)}
                /* Write the confirmation beside the setting. Its element is there before its words, so screen readers announce them. */
                function show(unit,state,text,again){
                    var it=about(unit),line=it.line;
                    if(!line||!line.isConnected){
                        if(!state)return;
                        line=it.line=document.createElement('div');
                        line.className='hpc-autosave';
                        line.innerHTML='<span class="hpc-autosave-mark" aria-hidden="true"></span><span class="hpc-autosave-text" role="status"></span><button type="button" hidden>Try again</button>';
                        line.querySelector('button').addEventListener('click',function(event){event.stopPropagation();send(unit)});
                        (unit.querySelector('[data-hpc-autosave-line]')||unit).append(line);
                    }
                    clearTimeout(it.timer);
                    it.state=state;
                    line.dataset.state=state;
                    line.querySelector('.hpc-autosave-mark').innerHTML=state==='saving'?'<span class="hexa-loader__ring"></span>':state==='saved'?'&#10003;':'';
                    line.querySelector('.hpc-autosave-text').textContent=text||'';
                    line.querySelector('button').hidden=!again;
                    if(state==='saved')it.timer=setTimeout(function(){show(unit,'')},SHOWN);
                }
                /* Look at a setting once its new value is final, and put it in line when it differs from what was sent last. */
                function check(unit){
                    var it=about(unit),now=read(unit);
                    clearTimeout(it.typing);
                    it.typing=0;
                    if(!root.contains(unit))return;
                    if(now===it.latest){if(it.state==='waiting'||it.state==='error')show(unit,'');return}
                    // The same value was just refused, and its reason still stands beside it.
                    if(now===it.refused&&it.state==='error')return;
                    var ready=o.ready(unit);
                    if(ready===true)send(unit);
                    else if(ready)show(unit,'waiting',ready);
                }
                function send(unit){queue.add(unit);if(!busy)next()}
                /* Send the next setting. Each save starts when the one before it has been answered. */
                function next(){
                    var unit=queue.values().next().value;
                    if(!unit){busy=null;return}
                    queue.delete(unit);
                    var it=about(unit),sent=read(unit);
                    if(sent===it.latest){next();return}
                    it.latest=sent;
                    show(unit,'saving','Saving…');
                    busy=save(unit,values(unit)).then(function(result){
                        var newer=read(unit)!==sent;
                        if(result.tone==='error'){it.latest=it.stored;it.refused=sent;show(unit,'error',result.message,result.again)}
                        else{it.stored=sent;show(unit,result.tone==='warning'?'warning':'saved',result.message||'Saved')}
                        try{o.saved(result,unit,newer)}finally{next()}
                    });
                }
                /* Post one setting and always return an answer that can be shown. */
                async function save(unit,pairs){
                    var body=Object.entries(o.fields).concat(pairs),length=pairs.reduce(function(sum,pair){return sum+pair[1].length},0);
                    // A small save is finished by the browser even when the owner leaves the page meanwhile.
                    try{return await window.HexaWpCoreAjax.post(o.url,body,{keepalive:length<SMALL})}
                    catch(error){return{tone:'error',again:!!error.lost||error.code==='busy',message:error.code==='invalid_nonce'?OLD:'Not saved. '+error.message}}
                }
                /* Tell whether leaving now would lose something the owner typed. */
                function open(){return Array.from(known.keys()).some(function(unit){var it=known.get(unit);return(unit.isConnected&&it.state!==''&&['waiting','error'].includes(it.state))||queue.has(unit)})}
                /* Finish what is still being typed at once. */
                function flush(){known.forEach(function(it,unit){if(it.typing)check(unit)})}
                function on(target,name,listener,capture){target.addEventListener(name,listener,{capture:!!capture,signal:stop.signal})}
                root.querySelectorAll(o.unit).forEach(function(unit){if(unitOf(unit)===unit)about(unit)});
                // A setting added later is known from the moment it is reached, before it can change.
                ['focusin','pointerdown'].forEach(function(name){on(root,name,function(event){var unit=unitOf(event.target);if(unit)about(unit)},true)});
                on(root,'input',function(event){
                    var unit=unitOf(event.target);
                    if(!unit||!typed(event.target))return;
                    var it=about(unit);
                    clearTimeout(it.typing);
                    it.typing=setTimeout(function(){check(unit)},o.pause);
                });
                // Controls write their hidden value in their own listeners, so it is read once all of them had their turn.
                function touch(element){var unit=unitOf(element);if(unit)setTimeout(function(){check(unit)})}
                /* Take what a setting shows now as saved, after a script put the server's own values in it. */
                function accept(element){var unit=unitOf(element);if(unit){var it=about(unit);it.stored=it.latest=read(unit)}}
                on(root,'change',function(event){touch(event.target)});
                // A button can change a value too. A click into a text only places the cursor.
                on(root,'click',function(event){if(!event.target.matches('textarea,input'))touch(event.target)});
                on(root,'submit',function(event){event.preventDefault();var unit=unitOf(document.activeElement);if(unit)check(unit)});
                on(window,'beforeunload',function(event){if(!root.isConnected)return;flush();if(open())event.preventDefault()});
                return{touch:touch,show:show,accept:accept,settled:async function(){while(busy)await busy},detach:function(){flush();stop.abort()}};
            }
            window.HexaWpCoreAutoSave={attach:attach};
        })();
        </script>
        <?php
    }
}
