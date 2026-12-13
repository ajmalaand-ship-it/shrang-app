<style>
.admin-main:has(.settings-content){min-width:0;overflow-x:clip}
.admin-content.settings-content{padding:clamp(14px,2vw,36px);max-width:none;min-width:0}
#settings-desk [hidden]{display:none}
#settings-desk header,.save-group,.setting,.measure{display:flex;align-items:center;justify-content:space-between;gap:14px}
#settings-desk header{margin-bottom:24px}
.settings-layout{display:grid;grid-template-columns:clamp(240px,22vw,325px) minmax(0,1fr);gap:24px;align-items:start}
.settings-layout nav,.settings-layout section,#matches{background:var(--sh-dark-2);border:1px solid #453c36;border-radius:18px;padding:8px}
.settings-layout nav button,#matches button{display:flex;align-items:center;gap:12px;border:1px solid transparent;background:none;color:inherit;font:inherit;font-weight:600;text-align:start;width:100%;padding:12px;border-radius:12px;cursor:pointer}
.settings-layout svg{flex:none}
.settings-layout small{display:block;color:#c5bbb4;font-size:14px;font-weight:400;line-height:1.45;margin-top:4px}
.settings-layout nav button:hover,#matches button:hover,.setting:focus-within{background:#ffffff09}
.settings-layout nav button[aria-current=true]{background:#ff812419;border-color:#b5642e;color:var(--sh-orange-light)}
.settings-layout section{padding:clamp(14px,2vw,30px);overflow:visible}
.settings-layout h2{font-size:22px;margin:0 0 18px}
.setting{padding:16px 0;border-bottom:1px solid #ffffff15}
.setting label{font-weight:600;cursor:pointer}
.setting [role=switch]{appearance:none;flex:none;margin:0;width:46px;height:26px;border-radius:18px;background:#716a64;cursor:pointer;padding:3px;border:none}
.setting [role=switch]::before{content:'';display:block;width:20px;height:20px;border-radius:50%;background:white}
.setting [role=switch]:checked{background:var(--sh-orange)}
.setting [role=switch]:checked::before{margin-inline-start:20px}
.setting [role=group]{flex:none}
.setting input[type=email]{width:min(45%,380px)}
.measure{flex:none;justify-content:start;font-size:14px;width:205px}
.measure input.sh-input{width:105px}
.careful{border:1px solid #a84542;border-radius:14px;padding:16px;background:#eb463509;margin-top:16px}
.careful strong{color:#ff998f}
.save-group{padding:16px 0 0;position:sticky;bottom:0;background:var(--sh-dark-2);padding-bottom:10px}
.save-group button:disabled{opacity:.55}
#group-picker{display:none}
#settings-desk :focus-visible{outline:2px solid var(--sh-orange-light);outline-offset:2px}
.finder{position:relative;width:min(45%,440px)}
#matches{position:absolute;top:100%;width:100%;z-index:10;max-height:48vh;overflow:auto;box-shadow:0 10px 30px #0006}
@media(max-width:1100px){
.settings-layout{grid-template-columns:minmax(0,1fr);gap:12px}
.settings-layout nav{display:none}
#group-picker{display:block}
}
@media(max-width:680px){
#settings-desk header,.setting:has(.measure,.sh-input,[role=group]){flex-direction:column;align-items:stretch}
.finder,.setting input[type=email]{width:100%}
.careful{padding:12px}
}
#settings-menu{display:none}
@media(max-width:768px){
 .admin-body:has(.settings-content) .admin-sidebar{min-height:0;height:auto}
 .admin-body:has(.settings-content) .admin-sidebar__logo{justify-content:space-between;padding:10px 16px}
 .admin-sidebar:has(#settings-menu[aria-expanded=false]) :is(.admin-sidebar__nav,.admin-sidebar__footer){display:none}
 #settings-menu{display:inline-flex;padding:8px 12px}
}
</style>
