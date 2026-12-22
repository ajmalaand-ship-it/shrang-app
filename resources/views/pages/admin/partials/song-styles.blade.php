<style>
.song-art{background:linear-gradient(125deg,#492b26,#332729 55%,#483320);color:#ffa766}
.song-art img{position:absolute;inset:0}
.user-song-grid{grid-auto-rows:1fr}
.user-song-grid .user-song-card{display:flex;flex-direction:column;overflow:hidden}
.user-song-card.preview-selected,.user-song-card:has(a:hover),.user-song-card:focus-within{border-color:var(--sh-orange)}
.user-song-card .song-art{width:100%;flex:none}
.user-song-card .song-title{font-size:1rem;line-height:1.45;height:2.9em;margin:0;overflow-wrap:anywhere;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.user-song-card .song-title a{color:inherit}
.user-song-card .song-info{font-size:.85rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.song-tags{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.song-tags label{position:relative;z-index:1;cursor:pointer}
.song-transport{display:flex;align-items:center;gap:10px;flex-wrap:wrap;font-variant-numeric:tabular-nums}
.song-transport select{flex:1 1 185px;max-width:22rem;min-width:0}
.song-transport input{flex:2 1 130px;min-width:0;accent-color:var(--sh-orange);cursor:pointer;height:36px}
.song-transport button{min-width:42px;min-height:42px;padding:6px 10px}
.song-transport video:not([hidden]){display:block;flex-basis:100%;margin:auto}
.song-transport [hidden]{display:none}
.song-transport output{font-size:.85rem}
@media(max-width:680px){.song-transport select{flex-basis:100%;max-width:100%}.song-transport input{order:3;flex-basis:100%}.song-transport{gap:6px;justify-content:space-between}}
</style>
