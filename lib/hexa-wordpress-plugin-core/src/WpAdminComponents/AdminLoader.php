<?php

namespace Hexa\PluginCore\WpAdminComponents;

use Hexa\PluginCore\PublicComponents\Loader;

/**
 * Core's loader for admin screens: the same ring and states as the public one, in the admin's colors, with an inline
 * form for one line and a script that runs the wait.
 *
 * `HexaWpCoreLoader.run( loader, work )` shows it, says when the wait is long, and on a failure gives the reason and a
 * button that tries again. Use it wherever a screen fills a part of itself later.
 */
final class AdminLoader {
    /** What a loader says when the host has no words of its own. */
    private const WORDS = [
        'slow'   => 'This is taking longer than usual. Reload the page if it stays like this.',
        'failed' => 'This could not be loaded.',
        'retry'  => 'Try again',
    ];

    /**
     * Print one loader. `compact` puts a small ring beside the text; `hidden` keeps it out of sight until a script starts it.
     *
     * @param array{label?:string,slow?:string,failed?:string,retry?:string,class?:string,compact?:bool,hidden?:bool} $args
     */
    public static function render( array $args = [] ): string {
        self::render_assets();
        $class = trim( 'hpc-loader ' . ( ! empty( $args['compact'] ) ? 'is-compact ' : '' ) . ( $args['class'] ?? '' ) );
        $html  = Loader::html( [ 'class' => $class ] + $args + self::WORDS );

        return empty( $args['hidden'] ) ? $html : (string) preg_replace( '/^<div /', '<div hidden ', $html );
    }

    /** Print the styles and the script once per page. */
    public static function render_assets(): void {
        static $rendered = false;
        if ( $rendered ) {
            return;
        }
        $rendered = true;
        CoreUi::render_assets();
        ?>
        <style>
            <?php echo Loader::css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed styles. ?>
            .hpc-loader{--hexa-loader-size:44px;--hexa-loader-color:var(--hpc-blue,#3157d5);--hexa-loader-text:#3a465a;--hexa-loader-radius:6px}
            /* Admin screens give every paragraph a margin and a color of their own. */
            .hpc-loader .hexa-loader__text{margin:0;color:var(--hexa-loader-text)}
            .hpc-loader.is-compact{--hexa-loader-size:18px;--hexa-loader-line:2px;flex-flow:row wrap;justify-content:flex-start;gap:8px 10px;padding:0;text-align:left}
            .hpc-loader.is-compact .hexa-loader__text{flex:0 1 auto;max-width:76ch;font-size:13px}
            .hpc-loader[data-hexa-loader=failed]{--hexa-loader-text:#8f1f2d}
            .hpc-loader.is-compact[data-hexa-loader=failed] .hexa-loader__ring{display:none}
        </style>
        <script>
        (function(){
            if(window.HexaWpCoreLoader)return;
            var LONG=8000;
            /* Show one state with its own words, or with the reason the caller gives. */
            function state(loader,name,words){
                loader.hidden=false;
                loader.dataset.hexaLoader=name;
                loader.querySelector('.hexa-loader__text').textContent=words||loader.dataset[name]||loader.dataset.loading;
                var retry=loader.querySelector('[data-hexa-loader-retry]');
                if(retry)retry.hidden=name!=='failed';
            }
            /* Say that the wait is long, unless it has ended by then. */
            function patience(loader){
                return setTimeout(function(){if(loader.isConnected&&!loader.hidden&&loader.dataset.hexaLoader==='loading')state(loader,'slow')},LONG);
            }
            /* Show the loader until the work ends, and offer the same work again when it fails. Resolves with the first answer. */
            function run(loader,work){
                return new Promise(function(resolve){
                    async function attempt(){
                        state(loader,'loading');
                        var timer=patience(loader);
                        try{var result=await work();loader.hidden=true;resolve(result)}
                        catch(error){
                            if(!loader.isConnected||(error&&error.name==='AbortError'))return;
                            state(loader,'failed',error&&(error.refused||error.lost)?error.message:'');
                            var retry=loader.querySelector('[data-hexa-loader-retry]');
                            if(retry)retry.onclick=function(){retry.onclick=null;attempt()};
                        }finally{clearTimeout(timer)}
                    }
                    attempt();
                });
            }
            /* A loader whose script never came must not turn for ever without a word. */
            function watch(){document.querySelectorAll('.hpc-loader:not([hidden]):not([data-watched])').forEach(function(loader){loader.dataset.watched='1';patience(loader)})}
            window.HexaWpCoreLoader={state:state,run:run,done:function(loader){loader.hidden=true}};
            document.addEventListener('hexa-core-host-tab-loaded',watch);
            if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',watch);else watch();
        })();
        </script>
        <?php
    }
}
