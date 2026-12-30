(() => {
'use strict';
const root=document.getElementById('lg'), $=id=>document.getElementById('lg-'+id);
const {url,domain,name,token,live}=root.dataset;
const serper=root.dataset.provider==='serper',provider=serper?'Serper Maps':'DataForSEO';
const paidSource=serper?'serper':'live';
const form=$('form'), history=$('history'), business=$('business'), compare=$('compare');
let scan, draft=false, running=false, maps=[], generation=0, selected=0, dirty=false;
const sample={source:'sample', keyword:'Coffee shop', target:'Fjord Coffee', market:'Oslo', lat:59.915,lng:10.752, language:'no', size:7,spacing:400,channel:'maps',
    points:Array.from({length:49},(_,i)=>{
        const x=i%7-3,y=Math.floor(i/7)-3;
        const rank=(a,b)=>1+Math.round(((x-a)**2+(y-b)**2)*.86);
        return {state:'done',results:{own:{name:'Fjord Coffee',rank:rank(-1,0),lat:59.916,lng:10.745},
            east:{name:'East Roast',rank:rank(2,-1),lat:59.92,lng:10.766},
            south:{name:'Harbour Café',rank:rank(0,2),lat:59.908,lng:10.75}}};
    })};
function node(tag,text,cls){
    const el=document.createElement(tag);
    if(text!==undefined) el.textContent=text;
    if(cls) el.className=cls;
    return el;
}
function message(s=''){ $('message').textContent=s; }
async function request(path,body){
    const res=await fetch(url+path,{method:body?'POST':'GET',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':token},body:body?JSON.stringify(body):undefined});
    const json=await res.json();
    if(res.status===502)throw Error('Profile search failed. Check the provider account.');
    if(!res.ok) throw Error(res.status===422?Object.values(json.errors).flat()[0]:res.status===429?'Request limit reached. Resume later.':'Could not load this scan. Refresh and check your access.');
    return json;
}
function coords(g,i){
    const n=+g.size,m=(n-1)/2,d=g.spacing/(+g.workbook?111320:111195);
    return [Number(g.lat)+(m-Math.floor(i/n))*d, Number(g.lng)+(i%n-m)*d/Math.cos(g.lat*Math.PI/180)].map(x=>+x.toFixed(6));
}
const done=p=>p.state==='done';
const cell=i=>String.fromCharCode(65+Math.floor(i/5))+(i%5+1);
function pointLink(g,i,label){
    const link=node('a',label);
    const position=coords(g,i).map(x=>x.toFixed(6)).join(',');
    const q=encodeURIComponent(g.keyword.trim()).replace(/%20/g,'+');
    link.href='https://www.google.com/maps/search/'+q+'/@'+position+','+(+g.workbook?14:15)+'z?hl='+encodeURIComponent(g.language);
    link.target='_blank';link.rel='noopener noreferrer';
    link.title=position+' · '+g.keyword;
    return link;
}
function worksheet(){
    const sheet=$('sheet');
    sheet.hidden=!+scan.workbook||!scan.keyword.trim();
    sheet.replaceChildren();
    if(sheet.hidden)return;
    const links=node('nav');
    scan.points.forEach((p,i)=>{
        const a=pointLink(scan,i,cell(i)+' ↗');
        a.dataset.checked=done(p);
        a.onclick=()=>detail(scan,i,business.value);
        links.append(a);
    });
    sheet.append(node('h3','Google Maps · '+scan.keyword),node('p','Choose a point to open its search. The link centres the map there. Your device location may still affect results. Only enter a rank from an ordered list.'),links);
}
const rank=(p,key)=>p.results?.[key]?.rank;
function listings(g){
    const list=new Map([['own',{name:g.target,count:0}]]);
    for(const p of g.points) for(const [key,row] of Object.entries(p.results||{})){
        list.set(key,{...row,count:(list.get(key)?.count||0)+1});
    }
    return [...list].sort((a,b)=>b[1].count-a[1].count);
}
function choices(){
    business.replaceChildren(new Option(scan.target,'own'));
    compare.replaceChildren(new Option('Single grid',''));
    for(const [key,row] of listings(scan)) if(key!=='own'){
        const label=row.name+' · '+row.count+' points'+(row.address?' · '+row.address:'');
        business.add(new Option(label,key));
        compare.add(new Option(label,'r/'+key));
    }
    if(scan.source!=='sample') for(const o of history.options) if(!o.disabled && o.value!=='demo' && o.value!=scan.id) compare.add(new Option(o.text,'s/'+o.value));
    $('choices').hidden=draft;
}
function detail(g,i,key){
    const el=$('detail'), point=g.points[i], pos=coords(g,i);
    selected=i;
    const offset=(g.size-1)/2,x=i%g.size-offset,y=Math.floor(i/g.size)-offset;
    const direction=(y<0?'N':y>0?'S':'')+(x<0?'W':x>0?'E':'')||'Centre';
    el.replaceChildren(node('strong',(+g.workbook?cell(i):'Point '+(i+1))+' · '+direction+' · '+(Math.hypot(x,y)*g.spacing/1000).toFixed(1)+' km · '+pos.join(', ')));
    if(g.channel==='maps'&&g.keyword.trim())el.append(pointLink(g,i,'Search this point ↗'));
    if(draft){
        const field=node('input');
        Object.assign(field,{type:'number',min:0,max:100,placeholder:'Rank',value:rank(point,'own')??(done(point)?0:'')});
        field.max=+g.workbook?20:100;
        field.setAttribute('aria-label','Observed rank');
        const save=node('button','Set & next','btn primary');
        save.onclick=()=>{
            if(!field.reportValidity()) return;
            scan.points[i]=manual(field.value);
            dirty=true;
            selected=(i+1)%scan.points.length;
            draw();
            $('detail').querySelector('input').focus({preventScroll:true});
        };
        field.onkeydown=e=>{if(e.key==='Enter')save.click()};
        el.append(field,save);
        if(+g.workbook){
            const nf=node('button','NF · Outside top 20','btn');
            nf.onclick=()=>{field.value=0;save.click()};
            el.append(nf);
        }
        el.append(node('span','0 = absent · blank = unchecked'));
    } else {
        el.append(node('span',done(point)?(rank(point,key)?'Rank #'+rank(point,key):'Absent from checked results'):point.state==='incomplete'?'Incomplete results · excluded from scores':point.state));
        const rows=node('ol');
        for(const [id,row] of Object.entries(point.results||{}).sort((a,b)=>a[1].rank-b[1].rank)){
            const li=node('li',row.name+(row.rating?' · ★ '+row.rating:'')+(row.address?' · '+row.address:''));
            li.value=row.rank;
            if(id===key)li.style.fontWeight='bold';
            rows.append(li);
        }
        el.append(rows);
    }
}
function panel(g,key){
    const wrap=node('section'), area=node('div',undefined,'lg-map'), pts=g.points.map((_,i)=>coords(g,i));
    $('maps').append(wrap);
    const rows=listings(g), label=rows.find(x=>x[0]===key)?.[1].name||g.target;
    const checks=g.points.filter(done), ranks=checks.map(p=>rank(p,key)).filter(Boolean);
    const pct=n=>checks.length?Math.round(n/checks.length*100)+'%':'—';
    if(!draft)wrap.append(node('h3',label),node('small',g.market+' · '+g.keyword+' · '+g.channel+' · '+(g.created_at||g.source)));
    const stats=node('div',undefined,'lg-stats');
    for(const [title,val] of [['Avg. rank',ranks.length?(ranks.reduce((a,b)=>a+b,0)/ranks.length).toFixed(1):'—'],['Top 3',pct(ranks.filter(x=>x<=3).length)],['Found',pct(ranks.length)],['Checked',checks.length+'/'+pts.length]]){
        const box=node('div',title);box.append(node('b',val));stats.append(box);
    }
    if(+g.workbook){
        stats.children[1].firstChild.nodeValue='Top 3 · SoLV';
        const top=ranks.filter(x=>x<=3).length;
        for(const [key,val] of [['Top 3 points',top],['Top 10 points',ranks.filter(x=>x<=10).length],['NF',checks.length-ranks.length+' · '+pct(checks.length-ranks.length)]]){
            const box=node('div',key);box.append(node('b',checks.length?val:'—'));stats.append(box);
        }
    }
    if(!draft||checks.length)wrap.append(stats);
    wrap.append(area);
    const map=L.map(area,{scrollWheelZoom:false,zoomSnap:.1,zoomDelta:.5,attributionControl:true});
    maps.push(map);
    map.attributionControl.setPrefix(false);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'}).addTo(map);
    const fit=()=>map.fitBounds(pts,{padding:[37,37],maxZoom:18,animate:false});
    fit();
    const watcher=new ResizeObserver(()=>{map.invalidateSize();fit()});watcher.observe(area);
    map.on('unload',()=>watcher.disconnect());
    const diameter=Math.max(21,Math.min(39,Math.floor((Math.min(area.clientWidth,area.clientHeight)-65)/(g.size-1)) - 4));
    if($('pins').checked&&!draft) for(const [,row] of rows) if(row.lat!=null&&row.lng!=null){
        L.circleMarker([row.lat,row.lng],{radius:7,color:'white',fillColor:'#171433',fillOpacity:1}).bindTooltip(node('span',row.name)).addTo(map);
    }
    pts.forEach((pos,i)=>{
        const p=g.points[i],r=rank(p,key),code=r|| (done(p)?'×':p.state==='failed'?'!':p.state==='incomplete'?'?':p.state==='requested'?'…':'–');
        const cls=r?(r<=3?'best':r<=10?'good':r<=20?'mid':'low'):done(p)?'lost':'empty';
        const marker=L.marker(pos,{title:'Point '+(i+1)+' · '+code,icon:L.divIcon({className:'lg-dot '+cls,html:String(code),iconSize:[diameter,diameter]})}).addTo(map);
        marker.on('click',()=>detail(g,i,key));
    });
    if(draft) map.on('click',e=>{
        if(running)return;
        form.elements.lat.value=e.latlng.lat.toFixed(6);form.elements.lng.value=e.latlng.lng.toFixed(6);sync();
    });
}
async function draw(){
    const seq=++generation;
    for(const option of compare.options) option.disabled=option.value==='r/'+business.value;
    if(compare.value==='r/'+business.value)compare.value='';
    const choice=compare.value;
    let other;
    if(choice.startsWith('s/'))other=await request('/'+choice.slice(2));
    if(seq!==generation)return;
    maps.forEach(m=>m.remove());maps=[];$('maps').replaceChildren();
    $('source').textContent=draft?'UNSAVED GRID':scan.source==='sample'?'SAMPLE DATA · FICTIONAL BUSINESSES':scan.source==='serper'?'SERPER MAPS · FIRST PAGE · UP TO 20':scan.source==='live'?'DATAFORSEO':'MANUAL OBSERVATIONS';
    $('title').textContent=(scan.keyword||'New search')+' · '+(scan.channel==='maps'?'Google Maps':'Google organic');
    $('sub').textContent=draft?'Select a point to check its position. Click the map background to move the centre.':[scan.market,scan.size+' × '+scan.size,scan.spacing+' m spacing',scan.language,scan.profile_id?'Exact profile · '+scan.target:''].filter(Boolean).join(' · ');
    $('maps').classList.toggle('pair',!!choice);
    panel(scan,business.value);
    if(choice)panel(other||scan,other?'own':choice.slice(2));
    detail(scan,Math.min(selected,scan.points.length-1),business.value);
    worksheet();
    if(form){
        $('save').hidden=!draft||!scan.points.some(done);
        $('enter').hidden=!$('save').hidden;
        $('new').hidden=draft;
        history.hidden=draft;
        $('repeat').hidden=draft||running;
        $('resume').hidden=live!=='1'||running||scan.source!==paidSource||!scan.points.some(p=>p.state==='pending');
    }
}
async function load(){
    const seq=++generation;
    const empty=history.value==='empty';
    const data=empty||history.value==='demo'?sample:await request('/'+history.value);
    if(seq!==generation)return;
    scan=data;selected=Math.floor(scan.points.length/2);draft=false;dirty=false;
    if(form)form.hidden=true;
    if(form)$('shortcuts').hidden=!directory.length;
    $('main').hidden=empty;
    if(empty){
        $('new').hidden=false;history.hidden=false;history.disabled=false;
        message();refreshSummary();
        if(!directory.length){$('shortcuts').hidden=false;$('quick').hidden=true;$('hint').textContent='Choose New grid to add your first business.'}
        return;
    }
    history.disabled=false;
    message();choices();await draw();
    if(form)refreshSummary();
}
function manual(v){
    return v===''?{state:'pending'}:{state:'done',results:+v?{own:{name:scan.target,rank:+v}}:{}};
}
function fields(){return Object.fromEntries(new FormData(form))}
function sync(){
    const data=fields();
    if(!data.lat||!data.lng||!data.spacing||!['lat','lng','spacing'].every(k=>form.elements[k].validity.valid)){
        message('Enter valid coordinates and spacing to update the map.');return false;
    }
    const changed=['lat','lng','spacing','size','channel','keyword','target','language','profile_id','workbook'].some(k=>String(data[k])!==String(scan[k]??''));
    if(changed&&dirty&&!confirm('Changing this search clears the unsaved point ranks. Continue?')){
        for(const k of Object.keys(data))form.elements[k].value=scan[k];
        profileState();return false;
    }
    if(changed){data.points=Array.from({length:data.size**2},()=>manual(''));dirty=false;selected=Math.floor(data.points.length/2)}
    Object.assign(scan,data);profileState();choices();draw();message();return true;
}
function edit(repeat){
    const prev=scan||sample;
    draft=true;dirty=false;form.hidden=false;history.disabled=true;
    $('shortcuts').hidden=true;$('list').value='';$('saved').textContent='';
    scan={...prev,source:'manual',id:null,points:[]};
    for(const k of Object.keys(fields()))form.elements[k].value=prev[k]??'';
    form.elements.workbook.value=Number(prev.workbook)||0;
    $('query').value=$('feedback').textContent='';
    $('advanced').open=$('remember').open=false;
    $('main').hidden=false;
    updateSearch();
    $('results').replaceChildren();
    if(!repeat||prev.source==='sample'){
        form.elements.keyword.value='';form.elements.target.value='';
        form.elements.profile_id.value='';
        form.elements.market.value='';form.elements.size.value=5;form.elements.channel.value='maps';
        form.elements.workbook.value='1';form.elements.spacing.value=1500;
    }
    form.elements.target.readOnly=form.elements.channel.value==='organic';
    if(prev.source==='sample')form.elements.language.value='en';
    scan.size=0;sync();setList();(scan.channel==='maps'?$('query'):form.elements.keyword).focus();
}

function guard(fn){return async e=>{try{await fn(e)}catch(err){message(err.message)}}}
function lock(state){
    running=state;
    history.disabled=state||draft;
    for(const el of root.querySelectorAll('button:not(.leaflet-control),#lg-form input,#lg-form textarea,#lg-form select'))el.disabled=state;
}
async function collect(){
    lock(true);
    try{
        for(const [i,p] of scan.points.entries()){
            if(p.state!=='pending')continue;
            message('Checking point '+(i+1)+' of '+scan.points.length+'. Keep this page open.');
            scan.points[i]=await request('/'+scan.id+'/point',{index:i});
            if(scan.points[i].state==='failed'){
                message('Provider check failed. Scan paused to protect your credits. Review the provider account before continuing.');return;
            }
        }
        const partial=scan.points.filter(p=>p.state==='incomplete').length;
        message(partial?'Scan finished. '+partial+' points returned incomplete listings (?) and were excluded from scores.':'Scan finished. Only completed points count towards visibility.');
    } finally {lock(false);choices();await draw();refreshSummary()}
}
function ready(){
    const f=form.elements;
    if(f.channel.value==='maps'&&!f.profile_id.value&&$('query').value.trim()){
        if(!$('use').hidden)$('use').click();
        if(!f.profile_id.value){
            if(!$('feedback').textContent)$('feedback').textContent='Select the business or paste its full Google Maps link first.';
            $('query').focus();return false;
        }
    }
    if(!f.target.value.trim()){
        $('feedback').textContent='Select a business or paste its full Google Maps link.';
        $('query').focus();return false;
    }
    if(!f.market.value.trim())f.market.value=f.target.value.slice(0,100);
    return form.reportValidity()&&sync();
}
async function save(paid){
    if(running||!ready())return;
    if(paid&&!confirm('Send '+scan.points.length+' paid '+provider+' requests? This uses your provider balance.'))return;
    const parameters=fields();
    lock(true);
    try{
        const data=await request('',{...parameters,source:paid?'live':'manual',confirmed:paid,ranks:scan.points.map(p=>done(p)?rank(p,'own')||0:null)});
        history.prepend(new Option('#'+data.id+' · '+scan.keyword+' · '+scan.market+' · '+scan.channel,data.id));
        Object.assign(history.options[0].dataset,{profile:scan.profile_id,keyword:scan.keyword.trim(),book:scan.workbook});
        history.value=data.id;await load();
    }finally{lock(false)}
    if(paid)await collect();
}
function profileState(){
    const organic=scan.channel==='organic';
    if($('run'))$('run').hidden=organic&&serper;
    const auto=live==='1'&&!(organic&&serper);
    $('mode-help').textContent=auto?provider+' · '+scan.points.length+' paid requests':'Manual mode · Automatic checks are off.';
    $('enter').classList.toggle('primary',!auto);
    $('summary').textContent=[organic?'Organic':'Maps',scan.size+' × '+scan.size,scan.spacing+' m apart',scan.language.toUpperCase()].join(' · ');
    $('lookup').hidden=!!scan.profile_id;
    $('finder').hidden=organic;
    $('modes').hidden=organic;
    $('remember').hidden=organic||!scan.profile_id;
    $('book').setAttribute('aria-pressed',String(!!+scan.workbook));
    $('standard').setAttribute('aria-pressed',String(!+scan.workbook));
    $('width').textContent=(scan.spacing*(scan.size-1)/2000).toFixed(2)+' km from centre to edge';
    form.elements.target.readOnly=organic||!!scan.profile_id;
    $('picked').hidden=!scan.profile_id;
    $('picked').querySelector('span').textContent=scan.target;
    $('picked').title=scan.profile_id||'';
    $('picked').querySelector('b').textContent=scan.market===scan.target?'Business':scan.market;
}
const directory=form?JSON.parse($('shortcuts').dataset.directory):[];
const suggestions=form?Array.from($('terms').options,o=>o.value):[];
let summaryVersion=0;
async function refreshSummary(){
    const seq=++summaryVersion,keyword=$('saved-terms').value.toLowerCase(),profile=$('locations').value;
    const match=Array.from(history.options).find(o=>o.dataset.book==='1'&&o.dataset.profile===profile&&o.dataset.keyword.toLowerCase()===keyword);
    const label=$('latest'),view=$('view');
    view.hidden=true;
    label.textContent='';
    if(!match||!keyword||!profile)return;
    label.textContent='Loading latest worksheet…';
    try{
        const g=String(scan?.id)===match.value&&!draft?scan:await request('/'+match.value);
        if(seq!==summaryVersion)return;
        const rows=g.points.filter(done), ranks=rows.map(p=>rank(p,'own')).filter(Boolean);
        const avg=ranks.length?(ranks.reduce((sum,r)=>sum+r,0)/ranks.length).toFixed(1):'—';
        const top=rows.length?Math.round(100*ranks.filter(r=>r<=3).length/rows.length)+'%':'—';
        label.textContent=[g.created_at,g.market,g.spacing+' m',rows.length+'/25 checked','Avg. rank '+avg,'Top 3 '+top,'NF '+(rows.length-ranks.length)].join(' · ');
        view.hidden=false;
        view.onclick=guard(async()=>{history.value=match.value;await load();$('maps').scrollIntoView()});
    }catch{if(seq===summaryVersion)label.textContent='Unable to load the latest grid.'}
}
function setList(){
    const row=directory.find(x=>x.profile_id===scan.profile_id);
    const terms=row?JSON.parse(row.keywords):[];
    $('list').value=terms.join('\n');
    $('terms').replaceChildren(...Array.from(new Set([...terms,...suggestions]),q=>new Option(q,q)));
    $('saved').textContent='';
}
function chooseProfile(row){
    const f=form.elements;
    const saved=directory.find(x=>x.profile_id===row.id);
    if(saved){
        f.language.value=saved.language;
        row={...row,address:row.address||saved.market,name:row.name||saved.target,lat:row.lat??saved.lat,lng:row.lng??saved.lng};
    }
    const label=(row.name||f.target.value||name).trim();
    const centred=row.lat!=null&&row.lng!=null&&Math.abs(row.lat)<=80&&Math.abs(row.lng)<=180;
    if(!label||label.length>255)throw Error('Enter a business name up to 255 characters.');
    if(centred){
        f.lat.value=Number(row.lat).toFixed(6);f.lng.value=Number(row.lng).toFixed(6);
    }else if(!confirm('This ID has no business coordinates. Keep the current grid centre and adjust it manually?'))return;
    f.target.value=label;f.profile_id.value=row.id;
    f.market.value=(row.address||label).slice(0,100);
    if(!sync())return;
    $('feedback').textContent=centred?'':'Check the grid centre before saving.';
    setList();
    $('results').replaceChildren();$('query').value='';
    f.keyword.focus();
}
function finderAction(fn){
    return async e=>{
        $('feedback').textContent='';
        try{await fn(e)}catch(err){$('feedback').textContent=err.message}
    };
}
function updateSearch(){
    const value=$('query').value.trim();
    const link=/^https?:\/\//i.test(value)||/^(?:ChI|Ei|GhI)[\w-]{12,}$/.test(value);
    $('use').hidden=!link;
    $('open').hidden=link;
    if($('find'))$('find').hidden=link;
    $('search-tip').textContent=link?'Check the pin after selecting the profile.':'Paste the full address bar link after opening a listing.';
}
if(form){
    const locations=$('locations'),terms=$('saved-terms'),f=form.elements;
    form.addEventListener('invalid',e=>{if($('advanced').contains(e.target))$('advanced').open=true},true);
    $('enter').onclick=()=>{
        if(!ready())return;
        $('detail').scrollIntoView({block:'center'});
        $('detail').querySelector('input').focus({preventScroll:true});
    };
    const current=()=>directory.find(x=>x.profile_id===locations.value);
    function keywords(){
        const row=current();
        const phrases=row?JSON.parse(row.keywords):[];
        $('quick-terms').replaceChildren(...phrases.map(q=>new Option(q,q)));
        terms.value=phrases[0]||'';
        $('start').disabled=!row;
        refreshSummary();
        $('hint').textContent=row?row.market+' · 5 × 5 grid · 1.5 km spacing':'No saved location matches. Choose New grid to add a business.';
    }
    function filter(){
        $('quick').hidden=!directory.length;
        const q=$('filter').value.trim().toLowerCase();
        const list=directory.filter(x=>[x.target,x.market,x.profile_id].join(' ').toLowerCase().includes(q));
        locations.replaceChildren(...list.map(x=>new Option(x.target+' · '+x.market,x.profile_id)));
        if(!list.length)locations.add(new Option('No matching profiles',''));
        keywords();
    }
    $('filter').oninput=filter;
    locations.onchange=keywords;
    terms.oninput=refreshSummary;
    terms.onkeydown=e=>{if(e.key==='Enter')$('start').click()};
    filter();
    $('start').onclick=()=>{
        const row=current();
        if(!row)return;
        edit(false);
        f.language.value=row.language;f.keyword.value=terms.value;
        chooseProfile({id:row.profile_id,name:row.target,address:row.market,lat:row.lat,lng:row.lng});
        form.scrollIntoView({block:'nearest'});
    };
    $('book').onclick=()=>{f.size.value='5';f.spacing.value=1500;f.workbook.value='1';sync()};
    $('standard').onclick=()=>{f.workbook.value='0';sync()};
    $('store').onclick=guard(async()=>{
        if(!f.market.value.trim())f.market.value=f.target.value.slice(0,100);
        if(!sync()||!scan.profile_id)return;
        const words=$('list').value.split(/\r?\n/).map(q=>q.trim()).filter(Boolean);
        if(scan.keyword.trim()&&!words.some(q=>q.toLowerCase()===scan.keyword.trim().toLowerCase()))words.push(scan.keyword.trim());
        const data={...fields(),keywords:words};
        $('saved').textContent='Saving…';
        lock(true);
        try{
            const row=await request('/directory',data);
            const existing=directory.find(x=>x.profile_id===row.profile_id);
            if(existing)Object.assign(existing,row);else directory.push(row);
            $('filter').value='';filter();locations.value=row.profile_id;keywords();setList();
            $('saved').textContent='Saved · '+words.length+' keywords';
        }catch(error){$('saved').textContent=error.message}
        finally{lock(false);$('start').disabled=!current()}
    });
    const query=()=>{
        const q=$('query').value.trim();
        if(q.length<2)throw Error('Enter the business name and city first.');
        return q;
    };
    $('open').onclick=finderAction(()=>window.open('https://www.google.com/maps/search/?api=1&query='+encodeURIComponent(query()),'_blank','noopener,noreferrer'));
    $('use').onclick=finderAction(()=>chooseProfile(parseGridProfile($('query').value)));
    $('clear').onclick=()=>{
        form.elements.profile_id.value='';
        form.elements.target.value='';form.elements.market.value='';
        if(sync()){setList();$('feedback').textContent='';updateSearch();$('query').focus()}
    };
    $('query').onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();$($('use').hidden?'open':'use').click()}};
    $('query').oninput=()=>{updateSearch();$('results').replaceChildren();$('feedback').textContent=''};
    if($('find'))$('find').onclick=finderAction(async()=>{
        const q=query(),{lat,lng,language}=fields();
        if(!confirm('Use one paid '+provider+' request to look up “'+q+'” near the grid centre?'))return;
        $('results').replaceChildren();$('feedback').textContent='Finding businesses…';
        lock(true);
        try{
            const results=await request('/profiles',{query:q,language,lat,lng,confirmed:true});
            $('feedback').textContent=results.length?'Choose the correct address.':'No profiles found. Try the street name or move the grid centre.';
            for(const row of results){
                const button=node('button');
                button.type='button';
                button.append(node('strong',row.name+(row.rating?' · ★ '+row.rating:'')),node('small',row.address||[row.lat,row.lng].join(', ')));
                button.onclick=finderAction(()=>chooseProfile(row));
                $('results').append(button);
            }
        }finally{lock(false)}
    });
    $('new').onclick=()=>{if(!dirty||confirm('Discard unsaved ranks?'))edit(false)};
    $('repeat').onclick=()=>edit(true);
    $('cancel').onclick=guard(()=>{if(!dirty||confirm('Discard unsaved ranks?'))return load()});
    form.onchange=e=>{
        if(!e.target.name)return;
        if(e.target.name==='size'&&e.target.value!=='5')form.elements.workbook.value='0';
        if(e.target.name==='channel'){
            const organic=e.target.value==='organic';
            if(organic)form.elements.workbook.value='0';
            form.elements.profile_id.value='';
            form.elements.target.readOnly=organic;
            form.elements.target.value=organic?domain:name;
        }
        sync();
    };
    form.noValidate=true;
    form.onsubmit=guard(e=>{e.preventDefault();if($('save').hidden){$('enter').click();return}return save(false)});
    if($('run'))$('run').onclick=guard(()=>save(true));
    $('resume').onclick=guard(()=>{
        const n=scan.points.filter(p=>p.state==='pending').length;
        if(confirm('Continue with '+n+' paid requests?'))return collect();
    });
    $('import').onclick=()=>$('file').click();
    $('file').onchange=guard(async e=>{
        e.stopPropagation();
        const file=e.target.files[0];e.target.value='';
        if(!file||!sync())return;
        if(file.size>50000)throw Error('Choose a grid CSV smaller than 50 KB.');
        const lines=(await file.text()).trim().split(/\r?\n/);
        if(lines.shift()!=='point,latitude,longitude,rank'||lines.length!==scan.points.length)throw Error('Use the exported template for this grid.');
        const next=lines.map((line,i)=>{
            const [id,a,b,r,...extra]=line.split(',').map(s=>s.trim());
            const [lat,lng]=coords(scan,i);
            if(extra.length||+id!==i+1||!a||!b||+a!==lat||+b!==lng||r===undefined||!/^(?:\d{1,3})?$/.test(r)||+r>100)throw Error('Check coordinates and rank on CSV row '+(i+2));
            if(+scan.workbook&&+r>20)throw Error('Use 1–20 or 0 for NF.');
            return manual(r);
        });
        scan.points=next;dirty=true;await draw();message('Imported. Save observations to keep this scan.');
    });
}
$('export').onclick=()=>{
    const lines=scan.points.map((p,i)=>[i+1,...coords(scan,i),done(p)?rank(p,business.value)||0:''].join(','));
    const link=node('a');link.download='rankpulse-'+scan.source+'-'+(scan.id||'grid')+'.csv';
    link.href=URL.createObjectURL(new Blob(['point,latitude,longitude,rank\n'+lines.join('\n')],{type:'text/csv'}));
    link.click();setTimeout(()=>URL.revokeObjectURL(link.href),1000);
};
history.onchange=guard(load);
business.onchange=compare.onchange=$('pins').onchange=guard(draw);
guard(load)();
})();
