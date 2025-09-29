(function () {
  var BOOT = (window.DORP_BOOT || {});
  var DATA = BOOT.json || { records: [], page_size: 20 };

  var records = Array.isArray(DATA.records) ? DATA.records : [];

  // تبدیل ارقام و نرمال‌سازی
  var dmap = {'۰':'0','۱':'1','۲':'2','۳':'3','۴':'4','۵':'5','۶':'6','۷':'7','۸':'8','۹':'9','٠':'0','١':'1','٢':'2','٣':'3','٤':'4','٥':'5','٦':'6','٧':'7','٨':'8','٩':'9'};
  function toLatinDigits(s){ return String(s||'').replace(/[۰-۹٠-٩]/g,function(ch){return dmap[ch]||ch;}); }
  function norm(s){ return toLatinDigits(s).replace(/\u00A0/g,' ').toLowerCase().replace(/\s+/g,' ').trim(); }
  function pad(n){ n=parseInt(n,10)||0; return (n<10?'0':'')+n; }

  // سرچ + تب‌ها
  function filterByQueryAndTab(q, tab){
    var pool = records.slice();
    if (tab === 'purchase') pool = pool.filter(function(r){return r.type==='purchase';});
    if (tab === 'sale')     pool = pool.filter(function(r){return r.type==='sale';});
    if(!q) return pool;
    var toks = norm(q).split(' ').filter(Boolean);
    if(toks.length===0) return pool;
    return pool.filter(function(r){
      var hay1 = norm(r.search||'') + ' ' + norm(r.order_display||'');
      var hay2 = hay1.replace(/[,\u060C\u066C]/g,'');
      return toks.every(function(t){ return hay1.indexOf(t)!==-1 || hay2.indexOf(t)!==-1; });
    });
  }

  // تاریخ شمسی از Timestamp (sec)
  function formatJalaliFromTS(ts){
    ts = parseInt(ts,10)||0; if(!ts) return '—';
    var d = new Date(ts*1000);
    if (isNaN(d)) return '—';
    var gy=d.getFullYear(), gm=d.getMonth()+1, gd=d.getDate();
    if (!window.jalaali || !jalaali.toJalaali) return gy+'/'+pad(gm)+'/'+pad(gd)+' '+pad(d.getHours())+':'+pad(d.getMinutes());
    var j = jalaali.toJalaali(gy,gm,gd);
    return j.jy+'/'+pad(j.jm)+'/'+pad(j.jd)+' '+pad(d.getHours())+':'+pad(d.getMinutes());
  }

  // ورودی شمسی → میلادی "YYYY-MM-DD"
  function jalaliToGregorianStr(jStr){
    var t = toLatinDigits(jStr).trim();
    var m = /^(\d{3,4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/.exec(t);
    if(!m || !window.jalaali || !jalaali.toGregorian) return '';
    var jy=+m[1], jm=+m[2], jd=+m[3];
    var g = jalaali.toGregorian(jy, jm, jd);
    if(!g || !g.gy) return '';
    return g.gy + '-' + pad(g.gm) + '-' + pad(g.gd);
  }
  function parseGregorianDayToRange(g){ // "YYYY-MM-DD" → [start,end] (sec)
    if(!g) return null;
    var d = new Date(g+'T00:00:00');
    if (isNaN(d)) return null;
    var start = Math.floor(d.getTime()/1000);
    var end   = Math.floor((d.getTime() + 24*60*60*1000 - 1)/1000);
    return [start,end];
  }
  function filterByDate(pool){
    var faFrom = document.getElementById('dorp-from-fa').value;
    var faTo   = document.getElementById('dorp-to-fa').value;
    var gFrom = jalaliToGregorianStr(faFrom);
    var gTo   = jalaliToGregorianStr(faTo);
    var rFrom = gFrom ? parseGregorianDayToRange(gFrom) : null;
    var rTo   = gTo   ? parseGregorianDayToRange(gTo)   : null;
    if(!rFrom && !rTo) return pool;
    var start = rFrom ? rFrom[0] : null;
    var end   = rTo   ? rTo[1]   : null;
    return pool.filter(function(r){
      var ts = parseInt(r.created_ts,10)||0; // معیار: زمان ثبت
      if (start && ts < start) return false;
      if (end   && ts > end)   return false;
      return true;
    });
  }

  // رندر کارت‌ها
  function esc(s){ return String(s||'').replace(/[&<>"]/g,function(c){return({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]);}); }
  function attr(s){ return esc(String(s||'')).replace(/"/g,'&quot;'); }
  function slug(s){ return String(s||'').toLowerCase().replace(/[^\w-]+/g,''); }
  function row(label,value,isHtml){ return '<tr><th>'+esc(label)+'</th><td>'+(isHtml?value:esc(value||''))+'</td></tr>'; }

  function renderPurchase(r){
    var items = Array.isArray(r.items)? r.items : [];
    var itemsHtml = items.length? (function(){
      var h='<table class="sale-table" style="margin:0"><thead><tr><th>نام کالا</th><th style="width:10%">تعداد</th><th style="width:18%">قیمت واحد</th><th style="width:18%">جمع ردیف</th><th>سریال</th></tr></thead><tbody>';
      items.forEach(function(it){
        h+='<tr><td>'+esc(it.name||'')+'</td><td>'+esc(String(it.qty||''))+'</td><td>'+esc(it.unit_price_txt||'')+'</td><td>'+esc(it.line_total_txt||'')+'</td><td>'+esc(Array.isArray(it.serials)?it.serials.join('، '):'')+'</td></tr>';
      }); return h+'</tbody></table>';
    })() : '<span class="muted">—</span>';

    var rec='—';
    if(Array.isArray(r.receipts)&&r.receipts.length){
      rec=''; r.receipts.forEach(function(u){
        if (/\.(jpe?g|png|gif|webp)$/i.test(u)) rec+='<a href="'+attr(u)+'" target="_blank" rel="nofollow noopener"><img class="thumb" src="'+attr(u)+'" alt=""></a>';
        else if (/\.pdf$/i.test(u))            rec+='<a href="'+attr(u)+'" target="_blank" rel="nofollow noopener">دانلود PDF</a> ';
        else                                   rec+='<a href="'+attr(u)+'" target="_blank" rel="nofollow noopener">دانلود فایل</a> ';
      });
    }
    var faDate = formatJalaliFromTS(r.order_ts || r.created_ts);
    var html='<article class="order-card"><h3>سفارش خرید</h3><table class="sale-table"><tbody>';
    html+=row('شماره سفارش', r.order_display||'—');
    html+=row('نام مشتری', r.customer||'—');
    html+=row('موبایل', r.phone||'—');
    html+=row('تاریخ سفارش', faDate);
    html+=row('وضعیت سفارش','<span class="status--'+slug(r.status)+'">'+esc(r.status||'—')+'</span>',true);
    html+=row('اقلام سفارش', itemsHtml, true);
    if(r.order_total) html+=row('جمع کل', r.order_total);
    var meta = '<div>نوع تسویه: <b>'+esc(r.settlement||'—')+'</b></div>'
             + '<div>شناسه پرداخت: <b>'+esc(r.payment_id||'—')+'</b></div>'
             + '<div>کد پیگیری فیش: <b>'+esc(r.deposit_code||'—')+'</b></div>'
             + '<div>تاریخ (فرم): <b>'+esc(r.form_date||'—')+'</b></div>'
             + '<div>شعبه برای تحویل: <b>'+esc(r.branch||'—')+'</b></div>';
    html+=row('اطلاعات تکمیلی فرم', meta, true);
    html+=row('رسید بانکی', '<div class="thumbs">'+rec+'</div>', true);
    html+='</tbody></table></article>';
    return html;
  }

  function renderSale(r){
    var imgs='—';
    if(Array.isArray(r.images)&&r.images.length){
      imgs=''; r.images.forEach(function(u){
        if (/\.(jpe?g|png|gif|webp)$/i.test(u)) imgs+='<a href="'+attr(u)+'" target="_blank" rel="nofollow noopener"><img src="'+attr(u)+'" alt="" class="thumb"></a>';
        else imgs+='<a href="'+attr(u)+'" target="_blank" rel="nofollow noopener">دانلود</a> ';
      });
    }
    var html='<article class="order-card"><h3>سفارش فروش</h3><table class="sale-table"><tbody>';
    html+=row('شماره سفارش', r.order_display||'—');
    html+=row('نام مشتری', r.customer||'—');
    html+=row('موبایل', r.phone||'—');
    html+=row('وضعیت','<span class="status--'+slug(r.status)+'">'+esc(r.status||'—')+'</span>',true);
    html+=row('تعداد', r.qty||'—');
    html+=row('عکس کالا', imgs, true);
    html+=row('تعیین زمان مراجعه حضوری', r.visit_time||'—');
    html+=row('شعبه تحویل', r.branch||'—');
    html+=row('عنوان محصول', r.product_title||'—');
    html+=row('قیمت محصول', r.product_price_txt||'—');
    html+='</tbody></table></article>';
    return html;
  }

  // وضعیت UI
  var state={ q:'', tab:'all' };

  // DOM
  var $q        = document.getElementById('dorp-q');
  var $list     = document.getElementById('dorp-list');
  var $tabAll   = document.getElementById('dorp-tab-all');
  var $tabBuy   = document.getElementById('dorp-tab-buy');
  var $tabSell  = document.getElementById('dorp-tab-sell');
  var $from     = document.getElementById('dorp-from-fa');
  var $to       = document.getElementById('dorp-to-fa');
  var $btnPDF   = document.getElementById('dorp-export-pdf');
  var $btnXLSX  = document.getElementById('dorp-export-xlsx');

  function render(){
    var pool = filterByQueryAndTab(state.q, state.tab);
    pool = filterByDate(pool);
    var html=''; pool.forEach(function(r){ html += (r.type==='purchase')?renderPurchase(r):renderSale(r); });
    $list.innerHTML = html || '<div class="muted">نتیجه‌ای پیدا نشد.</div>';
  }
  function setTab(tab){
    state.tab = tab;
    [$tabAll,$tabBuy,$tabSell].forEach(function(el){ el.classList.remove('is-active'); el.setAttribute('aria-selected','false'); });
    if(tab==='all'){ $tabAll.classList.add('is-active'); $tabAll.setAttribute('aria-selected','true'); }
    if(tab==='purchase'){ $tabBuy.classList.add('is-active'); $tabBuy.setAttribute('aria-selected','true'); }
    if(tab==='sale'){ $tabSell.classList.add('is-active'); $tabSell.setAttribute('aria-selected','true'); }
    render();
  }

  // رویدادها
  if ($q) $q.addEventListener('input', function(){ state.q=this.value; window.requestAnimationFrame(render); });
  if ($tabAll)  $tabAll.addEventListener('click', function(){ setTab('all'); });
  if ($tabBuy)  $tabBuy.addEventListener('click', function(){ setTab('purchase'); });
  if ($tabSell) $tabSell.addEventListener('click', function(){ setTab('sale'); });

  // Persian Datepicker روی ورودی‌ها (ایزوله داخل iframe)
  (function initJalaliPickers(){
    var $ = window.jQuery;
    if (!$ || !$.fn || !$.fn.persianDatepicker) return; // اگر CDN لود نشد، ورودی دستی کار می‌کند

    function picker($el){
      $el.persianDatepicker({
        format: 'YYYY/MM/DD',
        autoClose: true,
        initialValue: false,
        observer: true,
        toolbox: { calendarSwitch: { enabled: false } },
        onSelect: function(){ render(); }
      });
    }
    if ($from) picker(jQuery($from));
    if ($to)   picker(jQuery($to));
  })();

  // خروجی PDF
  async function exportPDF(){
    var jsPDF = window.jspdf && window.jspdf.jsPDF;
    if (!jsPDF || typeof html2canvas === 'undefined'){ alert('کتابخانه‌های PDF هنوز بارگذاری نشده‌اند.'); return; }

    var pool = filterByDate(filterByQueryAndTab(state.q, state.tab));
    if (pool.length===0){ alert('موردی مطابق با فیلترها یافت نشد.'); return; }

    var tmp = document.createElement('div');
    tmp.style.position='fixed'; tmp.style.left='-99999px'; tmp.style.top='0'; tmp.style.width='800px';
    document.body.appendChild(tmp);
    pool.forEach(function(r){ tmp.insertAdjacentHTML('beforeend', (r.type==='purchase')?renderPurchase(r):renderSale(r)); });

    var cards = tmp.querySelectorAll('.order-card');
    var doc = new jsPDF('p','pt','a4');
    var pageWidth = doc.internal.pageSize.getWidth();
    var margin = 24;

    for (var i=0;i<cards.length;i++){
      var el = cards[i];
      el.style.background = '#ffffff';
      el.style.maxWidth = '100%';
      var canvas = await html2canvas(el, {scale:2, backgroundColor:'#ffffff'});
      var imgData = canvas.toDataURL('image/jpeg', 0.95);
      var imgWidth = pageWidth - 2*margin;
      var ratio = imgWidth / canvas.width;
      var imgHeight = canvas.height * ratio;
      if (i>0) doc.addPage();
      doc.addImage(imgData, 'JPEG', margin, margin, imgWidth, imgHeight);
    }
    document.body.removeChild(tmp);

    var tabName = state.tab==='purchase'?'khariid':(state.tab==='sale'?'forush':'hameh');
    var faFrom = ($from && $from.value) ? $from.value : '';
    var faTo   = ($to   && $to.value)   ? $to.value   : '';
    var fn='orders_'+tabName+(faFrom?('_'+faFrom):'')+(faTo?('_تا_'+faTo):'')+'.pdf';
    doc.save(fn.replace(/\s+/g,'_'));
  }

  // خروجی Excel
  function autoFitCols(ws, rows){
    if (!rows || !rows.length) return;
    var headers = Object.keys(rows[0]);
    ws['!cols'] = headers.map(function(h){
      var maxLen = Math.max(
        (h||'').toString().length,
        rows.reduce(function(m, r){
          var v = (r[h]==null?'':String(r[h]));
          return Math.max(m, v.length);
        }, 0)
      );
      var wch = Math.min(60, Math.max(10, maxLen + 2));
      return { wch: wch };
    });
  }
  function buildRowsForExcel(pool){
    var rowsPurchase = [], rowsSale = [];
    pool.forEach(function(r){
      if (r.type === 'purchase') {
        var items = Array.isArray(r.items)? r.items : [];
        var itemsStr = items.map(function(it){
          var ser = Array.isArray(it.serials) && it.serials.length ? (' | سریال: ' + it.serials.join('، ')) : '';
          return (it.name||'') + ' ×' + (it.qty||'') + ' | ' + (it.unit_price_txt||'') + ' | ' + (it.line_total_txt||'') + ser;
        }).join('\n');
        rowsPurchase.push({
          'SID'                 : r.sid || '',
          'شماره سفارش'         : r.order_display || '',
          'شناسه سفارش'         : (r.order_id!=null?r.order_id:''),
          'تاریخ سفارش (شمسی)'  : formatJalaliFromTS(r.order_ts || r.created_ts),
          'وضعیت'               : r.status || '',
          'نام مشتری'           : r.customer || '',
          'موبایل'              : r.phone || '',
          'اقلام'               : itemsStr,
          'جمع کل'              : r.order_total || '',
          'نوع تسویه'           : r.settlement || '',
          'شناسه پرداخت'        : r.payment_id || '',
          'کد پیگیری فیش'       : r.deposit_code || '',
          'تاریخ (فرم)'         : r.form_date || '',
          'شعبه'                : r.branch || ''
        });
      } else if (r.type === 'sale') {
        rowsSale.push({
          'SID'                   : r.sid || '',
          'شماره سفارش'           : r.order_display || '',
          'وضعیت'                 : r.status || '',
          'نام مشتری'             : r.customer || '',
          'موبایل'                : r.phone || '',
          'تعداد'                 : r.qty || '',
          'تعیین زمان مراجعه'     : r.visit_time || '',
          '‌شعبه'                 : r.branch || '',
          'عنوان محصول'           : r.product_title || '',
          'قیمت محصول'            : r.product_price_txt || '',
          'تاریخ ثبت (شمسی)'      : formatJalaliFromTS(r.created_ts || 0)
        });
      }
    });
    return { rowsPurchase: rowsPurchase, rowsSale: rowsSale };
  }
  function exportXLSX(){
    if (typeof XLSX === 'undefined'){ alert('کتابخانه Excel هنوز بارگذاری نشده است.'); return; }
    var pool = filterByDate(filterByQueryAndTab(state.q, state.tab));
    if (pool.length === 0){ alert('موردی مطابق با فیلترها یافت نشد.'); return; }

    var wb = XLSX.utils.book_new();
    var parts = buildRowsForExcel(pool);

    if (parts.rowsPurchase && parts.rowsPurchase.length) {
      var ws1 = XLSX.utils.json_to_sheet(parts.rowsPurchase, { skipHeader: false });
      autoFitCols(ws1, parts.rowsPurchase);
      XLSX.utils.book_append_sheet(wb, ws1, 'خرید');
    }
    if (parts.rowsSale && parts.rowsSale.length) {
      var ws2 = XLSX.utils.json_to_sheet(parts.rowsSale, { skipHeader: false });
      autoFitCols(ws2, parts.rowsSale);
      XLSX.utils.book_append_sheet(wb, ws2, 'فروش');
    }

    var faFrom = ($from && $from.value) ? $from.value : '';
    var faTo   = ($to   && $to.value)   ? $to.value   : '';
    var tabName = state.tab==='purchase'?'khariid' : (state.tab==='sale'?'forush' : 'hameh');
    var fileName = 'orders_'+tabName+(faFrom?('_'+faFrom):'')+(faTo?('_تا_'+faTo):'')+'.xlsx';
    XLSX.writeFile(wb, fileName.replace(/\s+/g,'_'));
  }

  if ($btnPDF)  $btnPDF.addEventListener('click', exportPDF);
  if ($btnXLSX) $btnXLSX.addEventListener('click', exportXLSX);

  // رندر اولیه
  render();
})();
