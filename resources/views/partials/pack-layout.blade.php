<style>
    [data-three-packs] :is(.credits-packages,.home-pricing__packages) {
        grid-template-columns:minmax(0,1fr);
    }
    @media (min-width: 800px) {
        .sh-page-wrap[data-three-packs] {max-width:960px}
        .home-pricing[data-three-packs] {grid-template-columns:1fr}
        [data-three-packs] :is(.credits-packages,.home-pricing__packages) {
            grid-template-columns:repeat(3,minmax(0,1fr));
        }
    }
    @media (min-width: 1100px) {
        .home-pricing[data-three-packs] {grid-template-columns:1fr 3fr}
    }
</style>
