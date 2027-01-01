<?php

namespace Hexa\PluginCore\WpAdminAjax;

/**
 * The browser side of a guarded admin request: one place that sends it, reads the answer and says why it failed.
 *
 * `HexaWpCoreAjax.post()` pairs with an action registered in `AjaxActionRegistry`. Every failure arrives as an Error whose
 * message can be shown as it is, marked `lost` (no usable answer) or `refused` (the server said no, with its code).
 */
final class AjaxClient {
    /** Print the client once per page, before the first script that uses it. */
    public static function render_assets(): void {
        static $rendered = false;
        if ( $rendered ) {
            return;
        }
        $rendered = true;
        ?>
        <script>
        (function(){
            if(window.HexaWpCoreAjax)return;
            /* Make an error the caller can both show and tell apart. */
            function failure(message,about){return Object.assign(new Error(message),about)}
            /* Tell whether a value holds a file, which only a multipart body can carry. */
            function binary(value){return value instanceof Blob||(value&&typeof value==='object'&&Object.values(value).some(binary))}
            /* Write nested values the way PHP reads them back. */
            function append(body,key,value){
                if(value instanceof Blob){body.append(key,value);return}
                if(Array.isArray(value)){value.forEach(function(one){append(body,key+'[]',one)});return}
                if(value&&typeof value==='object'){Object.keys(value).forEach(function(name){append(body,key+'['+name+']',value[name])});return}
                body.append(key,value===undefined||value===null?'':value);
            }
            /* Turn plain fields, a list of pairs or a ready form into a request body. */
            function pack(fields){
                if(fields instanceof FormData||fields instanceof URLSearchParams)return fields;
                var pairs=Array.isArray(fields)?fields:Object.entries(fields||{});
                var body=pairs.some(function(pair){return binary(pair[1])})?new FormData():new URLSearchParams();
                pairs.forEach(function(pair){append(body,pair[0],pair[1])});
                return body;
            }
            /* Send one request. A stopped request keeps the browser's own error, so a caller can ignore it. */
            async function send(url,options){
                try{return await fetch(url,Object.assign({credentials:'same-origin'},options))}
                catch(error){if(error&&error.name==='AbortError')throw error;throw failure('This website did not answer.',{lost:true})}
            }
            /* Post to a registered action and return its data. */
            async function post(url,fields,options){
                options=options||{};
                var response=await send(url||window.ajaxurl,{method:'POST',body:pack(fields),signal:options.signal,keepalive:!!options.keepalive});
                var reply;
                try{reply=JSON.parse(await response.text())}
                catch(error){if(error&&error.name==='AbortError')throw error;throw failure('Server returned an invalid response (HTTP '+response.status+').',{lost:true,status:response.status})}
                if(reply&&reply.success)return reply.data||{};
                var about=reply&&reply.data||{};
                throw failure(about.message||about.error||'Request failed.',{refused:true,code:about.code||'',status:response.status});
            }
            /* Read a plain text file. A refusal is JSON with a normal status, so only real text counts as an answer. */
            async function text(url,options){
                var response=await send(url,{signal:options&&options.signal});
                if(!response.ok||!(response.headers.get('Content-Type')||'').startsWith('text/plain'))throw failure('The text could not be read. Reload the page, then try again.',{refused:true,status:response.status});
                return response.text();
            }
            window.HexaWpCoreAjax={post:post,text:text};
        })();
        </script>
        <?php
    }
}
