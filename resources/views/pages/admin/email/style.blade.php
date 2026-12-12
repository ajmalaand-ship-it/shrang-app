<style>
/* Twemoji Country Flags from country-flag-emoji-polyfill 0.1.10. */
@font-face{font-family:EmailFlags;src:url('/css/email/TwemojiCountryFlags.woff2') format('woff2');unicode-range:U+1F1E6-1F1FF}
.admin-main:has(.email-content){overflow-x:clip;min-width:0}
#maildesk #em-language,#maildesk #em-language option{font-family:EmailFlags,var(--sh-font-en)}
@font-face{font-family:Vazirmatn;src:url('/css/email/vazirmatn.woff2') format('woff2');font-weight:100 900}
.admin-content.email-content{padding:clamp(16px,2vw,36px);max-width:none;min-width:0}
#maildesk{display:grid;gap:20px;grid-template-columns:minmax(0,1fr);font-size:16px;line-height:1.45;--muted:#c1b7ab}
#maildesk [hidden]{display:none!important}
#maildesk :is(h2,p){margin:0}
#maildesk :is(button,select,summary,.em-switch){cursor:pointer}
#maildesk :focus-visible{outline:2px solid var(--sh-orange-light);outline-offset:2px}
#maildesk :is(.sh-btn,.sh-input){font-size:16px;margin:0}
#maildesk .sh-btn{min-height:44px;padding:10px 20px;white-space:nowrap}
#maildesk .sh-input{display:block;width:100%;min-width:0;padding:10px 13px;line-height:1.5;background:var(--sh-dark-2);border-color:#53493f;color:var(--sh-text)}
#maildesk .sh-input:focus{border-color:var(--sh-orange)}
#maildesk [dir=rtl]{font:18px/1.9 Vazirmatn,Tahoma,sans-serif}
#maildesk textarea{resize:vertical;min-height:48px}
#maildesk label:not(.em-line){display:grid;gap:6px;min-width:0;font-weight:600;font-size:15px}
#maildesk label .sh-input{font-weight:400}
#maildesk :is(.em-tools,.em-line,.em-title,.em-tabs,.em-segments){display:flex;align-items:center;gap:12px;flex-wrap:wrap}
#maildesk .em-line{justify-content:space-between}
#maildesk .em-overview{display:grid;grid-template-columns:minmax(405px,1fr) minmax(0,1.4fr);gap:16px}
#maildesk .em-control{padding:18px 20px;display:grid;gap:16px;align-content:center;background:linear-gradient(120deg,#362918,#211d16);border-color:#735325;--signal:#ffca68}
#maildesk .em-control.active{background:linear-gradient(120deg,#193329,#1d241e);border-color:#34644a;--signal:#82e3ae}
#maildesk .em-control strong{color:var(--signal);font-size:clamp(21px,1.75vw,30px);letter-spacing:-.025em}
#maildesk .em-control strong:before{content:'';display:inline-block;width:11px;height:11px;background:currentColor;border-radius:50%;margin:0 12px 3px 2px;box-shadow:0 0 0 5px color-mix(in srgb,currentColor 12%,transparent)}
#maildesk .em-settings{display:grid;grid-template-columns:105px minmax(0,1fr) auto;align-items:end;gap:12px}
#maildesk .em-switch{appearance:none;position:relative;width:48px;height:28px;border-radius:30px;border:1px solid #ffffff40;background:#615d57;flex:none}
#maildesk .em-switch:before{content:'';position:absolute;inset:3px auto 3px 3px;aspect-ratio:1;background:white;box-shadow:0 1px 4px #0004;border-radius:50%}
#maildesk .em-switch:checked{background:#208652}
#maildesk .em-switch:checked:before{left:auto;right:3px}
#maildesk .master{width:66px;height:36px}
#maildesk .em-switch:disabled{cursor:not-allowed;opacity:.65}
#maildesk .em-stats,#maildesk .em-counts{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
#maildesk .em-metric{padding:16px 12px;display:flex;flex-direction:column;justify-content:center;gap:5px;border:1px solid var(--sh-border);border-radius:16px;background:var(--sh-dark-3)}
#maildesk .em-metric span{font-size:15px;font-weight:600}
#maildesk .em-metric strong{font-size:clamp(26px,2.25vw,42px);font-variant-numeric:tabular-nums;line-height:1.25;color:var(--sh-orange-light)}
#maildesk .em-metric small,#maildesk p{color:var(--muted);font-size:14px}
#maildesk #em-dirty{color:#ffca68}
#maildesk .em-workspace{display:grid;grid-template-columns:clamp(348px,30%,445px) minmax(0,1fr);gap:20px;align-items:start}
#maildesk .em-list{padding:8px;max-height:max(610px,calc(100vh - 308px));overflow:auto;scrollbar-width:thin;scrollbar-color:#64574b transparent}
#maildesk .em-list h2,#maildesk .em-list summary{padding:12px 10px;font-weight:650;font-size:17px}
#maildesk .em-list h2 span{font-size:14px;color:var(--muted);margin-left:5px}
#maildesk .em-row{display:grid;grid-template-columns:36px minmax(0,1fr) auto;align-items:center;gap:10px;text-align:left;background:none;color:var(--sh-text);font:inherit;width:100%;padding:11px 9px;border-radius:12px;border:1px solid transparent}
#maildesk button.em-row:hover{background:var(--sh-dark-4)}
#maildesk .em-row[aria-current=true]{background:color-mix(in srgb,var(--accent) 10%,var(--sh-dark-3));border-color:color-mix(in srgb,var(--accent) 70%,transparent)}
#maildesk .em-row svg{width:36px;height:36px;stroke:var(--accent);stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;fill:none;padding:7px;border-radius:10px;background:color-mix(in srgb,var(--accent) 13%,transparent)}
#maildesk .em-desc small{display:block;font-size:14px;line-height:1.35;margin-top:3px;color:var(--muted)}
#maildesk .em-desc strong{font-weight:600}
#maildesk .em-pill{border-radius:99px;padding:4px 8px;font-size:12px;line-height:1.4;font-weight:700;white-space:nowrap}
#maildesk .on_label{background:#193d2e;color:#8aefb8}
#maildesk .off_label{background:#393939;color:#dedede}
#maildesk .always{background:#1b3452;color:#aad4ff}
#maildesk .em-detail{min-width:0;overflow:visible}
#maildesk .em-detail header{padding:22px 24px 12px;position:sticky;top:0;z-index:2;background:var(--sh-dark-3);border-radius:var(--sh-radius-lg) var(--sh-radius-lg) 0 0}
#maildesk .em-title h2{font-size:clamp(21px,1.7vw,29px);line-height:1.25;letter-spacing:-.02em}
#maildesk .em-tools{border-bottom:1px solid #ffffff20;padding:4px 24px 0}
#maildesk .em-tabs{gap:22px}
#maildesk .em-tabs button,#maildesk .em-segments button{color:var(--muted);font:inherit;font-weight:600;border:0;background:none;padding:16px 0;border-bottom:3px solid transparent}
#maildesk .em-tabs [aria-pressed=true]{color:var(--sh-orange-light);border-color:currentColor}
#maildesk #em-language{width:auto;max-width:100%;padding:7px 12px;margin-bottom:8px}
#maildesk [data-panel]{padding:22px 24px}
#maildesk .em-fields,#maildesk #em-readonly,#maildesk #em-preview,#maildesk #em-numbers{display:grid;gap:18px;grid-template-columns:minmax(0,1fr)}
#maildesk #em-actions{margin-top:18px}
#maildesk #em-readonly strong{color:#aad4ff}
#maildesk .em-segments{background:var(--sh-dark);padding:4px;gap:2px;border-radius:12px;width:fit-content}
#maildesk .em-segments button{font-size:15px;padding:8px 12px;border-radius:9px;border:none}
#maildesk .em-segments [aria-pressed=true]{color:var(--sh-text);background:#463929}
#maildesk .em-counts{grid-template-columns:repeat(3,minmax(0,1fr))}
#maildesk .em-counts .em-metric{background:var(--sh-dark-2);padding:18px}
#maildesk #em-frame-box{border-radius:14px;background:#100f0e;overflow:hidden}
#maildesk iframe{display:block;border:0;margin:auto;height:680px;width:100%;background:#171310}
#maildesk #email-result{margin:6px 24px 12px;color:#ffcb87;font-size:16px}
#maildesk #email-result.success{color:#8aefb8}
#maildesk #email-result.error{color:#ffaba3}
#maildesk .em-mobile,#em-menu{display:none}
@media(max-width:1400px){
 #maildesk .em-stats{grid-template-columns:repeat(2,minmax(0,1fr))}
 #maildesk .em-stats .em-metric{padding:12px;display:grid;grid-template-columns:1fr auto;align-items:center;gap:0}
 #maildesk .em-stats strong{grid-area:1/2/3/3;font-size:24px}
 #maildesk .em-overview{grid-template-columns:1.1fr 1fr}
}
@media(max-width:1170px){
 #maildesk .em-overview{grid-template-columns:minmax(0,1fr)}
 #maildesk .em-stats .em-metric{display:flex;align-items:start}
 #maildesk .em-stats{grid-template-columns:repeat(4,minmax(0,1fr))}
 #maildesk .em-workspace{grid-template-columns:320px minmax(0,1fr);gap:12px}
 #maildesk .em-detail header,#maildesk [data-panel]{padding:16px}
 #maildesk .em-tools{padding:0 16px}
 #maildesk .em-counts{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@media(max-width:1020px){
 #maildesk .em-workspace{grid-template-columns:minmax(0,1fr)}
 #maildesk .em-mobile{display:flex;justify-content:space-between}
 #maildesk .em-list{display:none;max-height:60vh}
 #maildesk .em-list.expanded{display:block}
}
@media(max-width:768px){
 .admin-body:has(.email-content) .admin-layout{grid-template-columns:minmax(0,1fr)}
 .admin-body:has(.email-content) .admin-sidebar{min-height:0;height:auto}
 .admin-body:has(.email-content) .admin-sidebar__logo{justify-content:space-between;padding:10px 16px}
 .admin-sidebar:has(#em-menu[aria-expanded=false]) :is(.admin-sidebar__nav,.admin-sidebar__footer){display:none}
 .admin-body:has(.email-content) .admin-topbar{padding:10px 16px}
 #em-menu{display:inline-flex;padding:8px 12px}
}
@media(max-width:620px){
 .admin-content.email-content{padding:12px}
 #maildesk,#maildesk .em-overview{gap:12px}
 #maildesk .em-settings{grid-template-columns:95px minmax(0,1fr);gap:10px}
 #maildesk .em-settings button{grid-column:1/-1}
 #maildesk .em-control{padding:14px;gap:12px}
 #maildesk .em-stats{grid-template-columns:repeat(2,minmax(0,1fr))}
 #maildesk .em-metric{gap:1px;padding:10px 12px}
 #maildesk .em-metric strong{font-size:24px}
 #maildesk .em-title{gap:8px;width:100%}
 #maildesk .em-title h2{flex:1}
 #maildesk .em-tools{flex-direction:column-reverse;align-items:stretch;gap:0}
 #maildesk .em-tabs{justify-content:space-around;gap:8px}
 #maildesk .em-tabs button{padding:12px 0}
 #maildesk .em-segments button{padding:9px}
 #maildesk .em-row{padding:10px 6px;gap:7px}
 #maildesk #em-test,#maildesk #em-actions button{width:100%}
}
</style>
