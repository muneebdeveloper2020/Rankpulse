// Parse locally. Never send pasted links to a redirect resolver.
function parseGridProfile(value) {
    const raw=value.trim();
    const invalid='Use a full Google Maps listing link or a Google Place ID.';
    if (/^[\w-]{15,255}$/.test(raw)) return {id:raw};
    let url;
    try {url=new URL(raw)} catch {throw Error(invalid)}
    if (url.hostname==='maps.app.goo.gl'||url.hostname==='goo.gl') throw Error('Open the short link first, then copy the full URL from your browser.');
    if (url.protocol!=='https:'||! /^(?:(?:www|maps)\.)?google\.(?:com|[a-z]{2}|(?:com|co)\.[a-z]{2})$/.test(url.hostname)) throw Error(invalid);
    const path=decodeURIComponent(url.pathname+url.search);
    const id=url.searchParams.get('query_place_id')||url.searchParams.get('place_id')||
        path.match(/!1s([\w-]{15,255})(?:!|$|\?)/)?.[1];
    const hex=path.match(/!1s0x[\da-f]+:0x([\da-f]{1,16})(?=!|$|\?)/i)?.[1];
    const cid=url.searchParams.get('cid')||(hex&&BigInt('0x'+hex).toString());
    const key=id&&/^[\w-]{10,255}$/.test(id)?id:cid&&/^\d{1,20}$/.test(cid)?'cid:'+cid:null;
    if(!key)throw Error('No listing ID found. Open an individual business on Maps or use Find Place ID.');
    // @ coordinates describe the viewport, which can be far from the listing.
    const coords=path.match(/!3d(-?[\d.]+)!4d(-?[\d.]+)/);
    const label=url.pathname.match(/\/place\/([^/]+)/)?.[1];
    return {id:key,name:label?decodeURIComponent(label.replace(/\+/g,' ')):url.searchParams.get('query'),
        lat:coords?.[1],lng:coords?.[2]};
}
