(() => {
  const form = document.querySelector('#analytics-filters');
  const dates = () => {
    for (const name of ['start','end']) form.elements[name].disabled = form.elements.range.value !== 'custom';
  };
  dates();
  form.elements.range.addEventListener('change',dates);
  form.addEventListener('submit',()=>{ form.querySelector('[role=status]').textContent='Preparing report...'; });
  window.addEventListener('pageshow',()=>{ form.querySelector('[role=status]').textContent=''; });
  const data=JSON.parse(document.querySelector('#analytics-series').textContent);
  const colors=['#245da3','#167455','#a45116'];
  const ns='http://www.w3.org/2000/svg';
  function shape(svg,type,attrs,content='') {
    const el=document.createElementNS(ns,type);
    for (const [k,v] of Object.entries(attrs)) el.setAttribute(k,v);
    el.textContent=content;
    svg.append(el);
    return el;
  }
  for (const card of document.querySelectorAll('.an-plot')) {
    const visual=card.querySelector('.an-visual');
    if (!visual) continue;
    const sla=card.dataset.kind==='sla';
    const keys=sla?['rate']:['created','resolved','closed'];
    const labels=sla?['Compliance %']:['Created','First resolved','First closed'];
    const value=(row,i)=>sla?(row.known?100*row.met/row.known:null):row[keys[i]];
    const svg=visual.querySelector('svg'), slider=visual.querySelector('[type=range]');
    const selected=keys.map(()=>true);
    const x=i=>data.length===1?313:38+550*i/(data.length-1);
    keys.forEach((key,i)=>{
      const lab=document.createElement('label'), box=document.createElement('input');
      lab.style.color=colors[i]; box.type='checkbox'; box.checked=true;
      box.addEventListener('change',()=>{ selected[i]=box.checked; draw(); });
      lab.append(box,labels[i]); visual.querySelector('.an-legend').append(lab);
    });
    function draw() {
      svg.replaceChildren();
      const max=sla?100:Math.max(1,...data.map(r=>Math.max(0,...keys.map((k,i)=>selected[i]?r[k]:0))));
      const y=v=>126-110*v/max;
      for (const tick of [0,max]) {
        shape(svg,'line',{x1:38,x2:588,y1:y(tick),y2:y(tick),stroke:'#d8e2ed'});
        shape(svg,'text',{x:33,y:y(tick)+4,'text-anchor':'end','font-size':12,fill:'#506780'},String(tick));
      }
      const pos=Number(slider.value), r=data[pos];
      shape(svg,'line',{x1:x(pos),x2:x(pos),y1:12,y2:127,stroke:'#9daebe','stroke-dasharray':'3 3'});
      const descriptions=[r.date];
      keys.forEach((key,i)=>{
        if (!selected[i]) return;
        let path='',move=true;
        data.forEach((row,j)=>{
          const v=value(row,i);
          if (v===null) { move=true; return; }
          path+=(move?'M':'L')+x(j)+' '+y(v)+' '; move=false;
          if (sla || data.length===1 || j===pos) shape(svg,'circle',{cx:x(j),cy:y(v),r:j===pos?4:2,fill:colors[i]});
        });
        shape(svg,'path',{d:path,fill:'none',stroke:colors[i],'stroke-width':2.5,'stroke-dasharray':['none','7 3','2 3'][i]});
        const v=value(r,i);
        descriptions.push(labels[i]+': '+(v===null?'N/A':sla?v.toFixed(1)+'% ('+r.met+'/'+r.known+')':v));
      });
      shape(svg,'text',{x:38,y:149,'font-size':12,fill:'#506780'},data[0].date);
      if(data.length>1) shape(svg,'text',{x:588,y:149,'text-anchor':'end','font-size':12,fill:'#506780'},data.at(-1).date);
      visual.querySelector('output').textContent=descriptions.join(' | ');
      const tip=document.createElementNS(ns,'title');
      tip.textContent=descriptions.join(' | ');
      svg.prepend(tip);
      slider.setAttribute('aria-valuetext',descriptions.join(', '));
    }
    visual.hidden=false; draw(); slider.addEventListener('input',draw);
    svg.addEventListener('pointermove',event=>{
      const point=new DOMPoint(event.clientX,event.clientY).matrixTransform(svg.getScreenCTM().inverse());
      const i=Math.max(0,Math.min(data.length-1,Math.round((point.x-38)*(data.length-1)/550)));
      if (+slider.value!==i) { slider.value=i; draw(); }
    });
  }
  const table=document.querySelector('.an-team'), body=table.tBodies[0];
  const rows=[...body.rows];
  document.querySelector('#find-tech').addEventListener('input',event=>{
    const needle=event.target.value.trim().toLowerCase();
    rows.forEach(r=>{ r.hidden=!r.cells[0].textContent.toLowerCase().includes(needle); });
    document.querySelector('#no-tech').hidden=rows.some(r=>!r.hidden);
  });
  for (const th of table.tHead.rows[0].cells) th.querySelector('button').addEventListener('click',()=>{
    const index=th.cellIndex, asc=th.getAttribute('aria-sort')!=='ascending';
    table.querySelectorAll('th').forEach(h=>h.removeAttribute('aria-sort'));
    th.setAttribute('aria-sort',asc?'ascending':'descending');
    rows.sort((a,b)=>{
      const l=a.cells[index].dataset.value,r=b.cells[index].dataset.value;
      if(l==='' || r==='') return (l==='')-(r==='');
      return (asc?1:-1)*(index===0?l.localeCompare(r):Number(l)-Number(r)) || a.cells[0].textContent.localeCompare(b.cells[0].textContent);
    });
    body.append(...rows);
  });
})();
