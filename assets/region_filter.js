(function(root) {
    'use strict';

    var EUROPE = ['albania','andorra','austria','belarus','belgium','bosnia and herzegovina','bulgaria','croatia','cyprus','czechia','denmark','estonia','finland','france','germany','greece','hungary','iceland','ireland','italy','kosovo','latvia','liechtenstein','lithuania','luxembourg','malta','moldova','monaco','montenegro','netherlands','north macedonia','norway','poland','portugal','romania','san marino','serbia','slovakia','slovenia','spain','sweden','switzerland','ukraine','united kingdom','vatican city','turkey'];
    var RUSSIA = ['russia'];
    var CENTRAL_ASIA = ['kazakhstan','kyrgyzstan','tajikistan','turkmenistan','uzbekistan'];
    var ASIA = ['afghanistan','armenia','azerbaijan','bahrain','bangladesh','bhutan','brunei','cambodia','china','georgia','hong kong','india','indonesia','iran','iraq','israel','japan','jordan','kuwait','laos','lebanon','macau','malaysia','maldives','mongolia','myanmar','nepal','north korea','oman','pakistan','palestine','philippines','qatar','saudi arabia','singapore','south korea','sri lanka','syria','taiwan','thailand','timor-leste','turkey','united arab emirates','vietnam','yemen'];

    function matchesMapRegion(country, region) {
        var value = String(country || '').trim().toLowerCase();
        if (region === 'europe') return EUROPE.indexOf(value) !== -1;
        if (region === 'russia') return RUSSIA.indexOf(value) !== -1;
        if (region === 'asia') return ASIA.indexOf(value) !== -1;
        if (region === 'central-asia') return CENTRAL_ASIA.indexOf(value) !== -1;
        if (region === 'china') return value === 'china';
        if (region === 'us') return value === 'united states';
        return true;
    }

    root.matchesMapRegion = matchesMapRegion;
    if (typeof module !== 'undefined' && module.exports) module.exports = { matchesMapRegion: matchesMapRegion };
}(typeof globalThis !== 'undefined' ? globalThis : this));
