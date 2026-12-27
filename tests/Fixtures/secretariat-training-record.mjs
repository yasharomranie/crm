import { chromium } from 'playwright';
import fs from 'node:fs/promises';
import path from 'node:path';

if (process.env.GITHUB_ACTIONS!=='true' || process.env.APP_URL!=='http://127.0.0.1:8000') throw Error('Ephemeral capture only');
const base=process.env.APP_URL, temp=process.env.RUNNER_TEMP, out=path.join(temp,'training');
const fixture=JSON.parse(await fs.readFile(path.join(temp,'secretariat-fixture.json'),'utf8'));
await fs.mkdir(out,{recursive:true});
const browser=await chromium.launch({headless:true,args:['--no-sandbox']});
const states={};
async function login(role) {
  if(states[role]) return states[role];
  const ctx=await browser.newContext({viewport:{width:1280,height:720}});
  const page=await ctx.newPage();
  const response=await page.goto(base+'/__secretariat_capture/'+role+'/'+fixture.nonce,{waitUntil:'domcontentloaded'});
  if(!response||response.status()>=400||page.url().endsWith('/login')) throw Error('Synthetic fixture login failed '+role+' status '+(response?.status()??'none'));
  states[role]=await ctx.storageState();
  await ctx.close();
  return states[role];
}
const url={
  dashboard:'/admin/management-secretariat-dashboard',create:'/admin/management-directive-create',
  setup:'/admin/management-secretariat-setup',assistant:'/admin/management-secretariat-assistant',
  reports:'/admin/management-secretariat-reports',training:'/admin/management-secretariat-training',
  commission:'/admin/form-submissions/'+fixture.submission,
};
const text=(p,v)=>p.getByText(v,{exact:true}).first();
const button=(p,v)=>p.getByRole('button',{name:v,exact:true}).first();
const wire=(p,v)=>p.locator('[wire\\:model="'+v+'"],[wire\\:model\\.live="'+v+'"]').first();
const results=[];
const selected=(process.env.TRAINING_IDS||'').split(',').map(x=>x.trim()).filter(Boolean);
const titles=JSON.parse(JSON.stringify({
 '01':'آشنایی با داشبورد و نقش‌ها','02':'جستجو و فیلتر','03':'ساخت پیش‌نویس','04':'صدور و مسئول','05':'ارجاع کمیسیون','06':'جدول فرم کمیسیون',
 '07':'نگاشت فرم و دبیر','08':'اعلام دریافت','09':'شروع کار','10':'گزارش پیشرفت','11':'اعلام مانع','12':'مستند خصوصی','13':'چک‌لیست','14':'زیرکار',
 '15':'درخواست تمدید','16':'تحویل گزارش','17':'بازگشت برای اصلاح','18':'تأیید نهایی','19':'گزارش و خروجی','20':'دبیر هوشمند','21':'نقش‌ها و سیاست AI',
 '22':'پیگیری و پوش','23':'رضایت پیامک','24':'بازوی بله','25':'اتصال حساب بله','26':'گزارش دوره‌ای'
}));
async function capture(id,role,section,perform) {
  if(selected.length && !selected.includes(id)) return;
  const events=[];
  let ctx,page,started=Date.now(),status='passed',error=null;
  try {
    const state=await login(role);
    ctx=await browser.newContext({storageState:state,viewport:{width:1280,height:720},recordVideo:{dir:out,size:{width:1280,height:720}},acceptDownloads:true});
    page=await ctx.newPage(); started=Date.now();
    page.on('dialog',d=>d.accept());
    let res=await page.goto(base+url[section],{waitUntil:'domcontentloaded',timeout:30000});
    if(!res||res.status()>=400||page.url().endsWith('/login'))throw Error('page unavailable '+(res?.status()??'none')+' '+page.url());
    await page.locator('main, .fi-main').first().waitFor({state:'visible',timeout:20000});
    await page.waitForTimeout(1000);
    async function step(locator,caption,action=null,after=null) {
      await locator.waitFor({state:'visible',timeout:15000});
      await locator.scrollIntoViewIfNeeded();
      await locator.evaluate(el=>el.scrollIntoView({block:'center',inline:'nearest',behavior:'instant'}));
      const rect=await locator.boundingBox(); if(!rect)throw Error('missing target geometry');
      const n=events.length+1,start=(Date.now()-started)/1000;
      await page.evaluate(({rect,n,caption,title,id})=>{
        document.querySelector('#training-overlay')?.remove();
        const root=document.createElement('div');root.id='training-overlay';
        root.style.cssText='position:fixed;inset:0;z-index:2147483647;pointer-events:none;font-family:Vazirmatn,Tahoma,sans-serif;direction:rtl';
        const badge=document.createElement('div');badge.textContent='درس '+id+' | '+title;
        badge.style.cssText='position:absolute;top:14px;left:16px;background:#1f2937;color:white;padding:10px 18px;border-radius:12px;font-size:17px;font-weight:700;box-shadow:0 6px 20px #0005';
        root.append(badge);
        const box=document.createElement('div');box.style.cssText='position:absolute;border:3px solid #f59e0b;box-shadow:0 0 0 5px #f59e0b45;border-radius:8px;left:'+Math.max(3,rect.x-5)+'px;top:'+Math.max(3,rect.y-5)+'px;width:'+Math.min(rect.width+10,innerWidth-Math.max(3,rect.x-5)-3)+'px;height:'+Math.min(rect.height+10,innerHeight-Math.max(3,rect.y-5)-3)+'px';
        root.append(box);
        const pointer=document.createElement('div');pointer.textContent='➜ '+n;
        pointer.style.cssText='position:absolute;direction:ltr;left:'+Math.max(10,Math.min(innerWidth-110,rect.x-90))+'px;top:'+Math.max(60,Math.min(innerHeight-140,rect.y+Math.min(rect.height,28)))+'px;color:#0f172a;background:#fbbf24;font-weight:800;font-size:21px;padding:7px 12px;border-radius:26px;box-shadow:0 4px 14px #0005';
        root.append(pointer);
        const cap=document.createElement('div');cap.textContent=caption;
        cap.style.cssText='position:absolute;bottom:15px;left:9%;right:9%;text-align:center;background:#111827ec;color:white;font-size:22px;line-height:1.55;border-radius:12px;padding:12px 20px;box-shadow:0 8px 20px #0005';
        root.append(cap);document.body.append(root);
      },{rect,n,caption,title:titles[id],id});
      const delay=Math.max(5000,Math.min(14000,caption.length*115+2000));
      await page.waitForTimeout(Math.round(delay*.65));
      if(action){await action();await page.waitForTimeout(1100);}
      if(after)await after();
      await page.waitForTimeout(Math.round(delay*.35));
      events.push({start,end:(Date.now()-started)/1000,text:caption});
      await page.evaluate(()=>document.querySelector('#training-overlay')?.remove());
    }
    const open=async key=>{
      const task=fixture.tasks[key];
      const b=page.getByRole('button',{name:task.title,exact:true}).first();
      await b.scrollIntoViewIfNeeded();await b.click();
      await page.getByText(task.title,{exact:true}).last().waitFor({state:'visible'});
      await page.waitForTimeout(700);
    };
    await perform(page,step,open);
    await page.waitForTimeout(500);
  } catch(e) {
    status='failed';error=String(e?.message??e).slice(0,1200);
    if(page)try{
      const diag=await page.evaluate(()=>({url:location.pathname,labels:[...document.querySelectorAll('label')].map(e=>e.innerText.trim()).filter(Boolean).slice(0,40),formFields:[...document.querySelectorAll('main input, main select, main textarea, main button')].map(e=>({tag:e.tagName,id:e.id,name:e.name,wire:[...e.attributes].filter(a=>a.name.startsWith('wire:model')).map(a=>a.value),bs:e.getBoundingClientRect().width>0})).slice(0,55),body:document.body.innerText.slice(0,900)}));
      console.log('DIAGNOSTIC',id,JSON.stringify(diag).slice(0,5000));
    }catch{}
    if(page)try{await page.screenshot({path:path.join(out,id+'-failure.png'),fullPage:true});}catch{}
  } finally {
    if(page&&ctx) {
      const video=page.video();
      await ctx.close();
      if(video)try{await video.saveAs(path.join(out,id+'.webm'));const raw=await video.path();if(raw!==path.join(out,id+'.webm'))await fs.unlink(raw).catch(()=>{});}catch{}
    }
    results.push({id,title:titles[id],role,section,status,error,events});
    await fs.writeFile(path.join(out,'capture-manifest.json'),JSON.stringify(results,null,2));
    console.log(id,status,error??'');
  }
}
const h=(p,v)=>p.getByText(v,{exact:true}).first();
const label=(p,v)=>p.getByText(v,{exact:true}).first();
const field=(p,k)=>p.locator('input[id$="'+k+'"],textarea[id$="'+k+'"],select[id$="'+k+'"],input[name$="'+k+'"],textarea[name$="'+k+'"],select[name$="'+k+'"],input[wire\\:model$="'+k+'"],textarea[wire\\:model$="'+k+'"],select[wire\\:model$="'+k+'"],input[wire\\:model\\.live$="'+k+'"],textarea[wire\\:model\\.live$="'+k+'"],select[wire\\:model\\.live$="'+k+'"]').filter({visible:true}).first();
const byAttr=(p,attr,value)=>p.locator('['+attr+'="'+value+'"]').first();
const choose=async(p,v,id)=>{let l=wire(p,v);await l.selectOption(String(id));};
const due=()=>{
 const parts=Object.fromEntries(new Intl.DateTimeFormat('fa-IR-u-ca-persian',{year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hourCycle:'h23',timeZone:'Asia/Tehran'}).formatToParts(new Date(Date.now()+4*86400000)).map(x=>[x.type,x.value]));
 return parts.year+'/'+parts.month+'/'+parts.day+' '+parts.hour+':'+parts.minute;
};
await capture('01','chair','dashboard',async(p,s)=>{await s(h(p,'مرکز کنترل دستورات مدیریت'),'این داشبورد آغاز کار رئیس هیئت مدیره است و فقط دستورات سازمان‌های مجاز را نمایش می‌دهد.');await s(h(p,'موارد معوق'),'از این قسمت دستورهای عقب افتاده را بررسی کنید.');await s(h(p,'نرخ تکمیل در موعد'),'درصد انجام به موقع فقط از دستورهای دارای مهلت و تاریخ پایان محاسبه می‌شود.');});
await capture('02','chair','dashboard',async(p,s)=>{await s(wire(p,'filterDraft.search'),'عنوان دستور را در جستجو وارد کنید.',()=>wire(p,'filterDraft.search').fill('نمونه دستور معوق'));await s(wire(p,'filterDraft.state'),'وضعیت را روی معوق بگذارید.',()=>wire(p,'filterDraft.state').selectOption('overdue'));await s(p.locator('form[wire\\:submit="applyFilters"] button[type=submit]').first(),'فیلتر را اعمال کنید تا فقط دستورهای منطبق دیده شوند.',()=>p.locator('form[wire\\:submit="applyFilters"] button[type=submit]').first().click());});
await capture('03','chair','create',async(p,s)=>{await s(field(p,'company_id'),'ابتدا سازمان را انتخاب کنید. پیش نویس تا زمان تکمیل اطلاعات صادر نمی‌شود.',()=>field(p,'company_id').selectOption(String(fixture.company)));await s(field(p,'title'),'عنوان روشن و قابل پیگیری وارد کنید.',()=>field(p,'title').fill('پیش نویس آموزشی'));await s(field(p,'description'),'شرح و نتیجه مورد انتظار را دقیق بنویسید.',async()=>{await field(p,'description').fill('بررسی مستند نمونه');await field(p,'expected_result').fill('ثبت نتیجه نمونه');});await s(button(p,'ذخیره پیش‌نویس'),'از دکمه ذخیره پیش نویس استفاده کنید؛ این دکمه دستور را به کارمند ارجاع نمی‌دهد.',()=>button(p,'ذخیره پیش‌نویس').click());});
await capture('04','chair','dashboard',async(p,s,o)=>{await o('draft');await s(wire(p,'targetUser'),'برای صدور پیش نویس، مسئول اجرای فعال همین سازمان را انتخاب کنید.',()=>choose(p,'targetUser',fixture.users.worker));await s(wire(p,'newDue'),'مهلت انجام را تعیین کنید.',()=>wire(p,'newDue').fill(due()));await s(button(p,'صدور پیش‌نویس'),'صدور پیش نویس را بزنید و ثبت را تأیید کنید.',()=>button(p,'صدور پیش‌نویس').click(),()=>h(p,'صدور دستور').last().waitFor({state:'visible',timeout:10000}).catch(()=>{}));});
await capture('05','chair','create',async(p,s)=>{await s(field(p,'company_id'),'سازمان را انتخاب کنید.',()=>field(p,'company_id').selectOption(String(fixture.company)));await s(field(p,'route'),'برای ارجاع کمیسیونی، مسیر ارجاع را از مستقیم به کمیسیون تغییر دهید.',()=>field(p,'route').selectOption('commission'));await s(field(p,'commission_id'),'کمیسیون مقصد را مشخص کنید.',()=>field(p,'commission_id').selectOption(String(fixture.commission)));await s(field(p,'title'),'عنوان، شرح و نتیجه مورد انتظار را وارد کنید.',async()=>{await field(p,'title').fill('ارجاع کمیسیونی آموزشی');await field(p,'description').fill('بررسی نمونه');await field(p,'expected_result').fill('نتیجه نمونه');});await s(button(p,'صدور دستور'),'پس از تکمیل اطلاعات، صدور دستور آن را در صف کمیسیون قرار می‌دهد.',()=>button(p,'صدور دستور').click());});
await capture('06','secretary','commission',async(p,s)=>{await s(p.getByText(/فرم کمیسیون نمونه/).first(),'این فرم موجود کمیسیون است؛ اطلاعات اصلی فرم تغییر نمی‌کند.');let target=p.getByText(/دستور نمونه کمیسیون/).first();await s(target,'دستور مدیریتی در جدول مستقل فرم نمایش داده می‌شود و شناسه و نتیجه آن قابل پیگیری است.');});
await capture('07','dev','setup',async(p,s)=>{await s(wire(p,'company'),'سازمان نمونه را انتخاب کنید.',()=>choose(p,'company',fixture.company));await s(wire(p,'templateId'),'فرم فعال کمیسیون را مشخص کنید.',()=>choose(p,'templateId',fixture.template));await s(wire(p,'commissionName'),'نام کمیسیون را وارد کنید و نگاشت را ثبت کنید.');await s(wire(p,'commissionId'),'دبیر مجاز همین کمیسیون را از بخش مسئول دبیرخانه مشخص کنید.');});
await capture('08','worker','dashboard',async(p,s,o)=>{await o('issued');await s(button(p,'اعلام دریافت'),'کارمند پس از دیدن دستور، دریافت آن را تأیید می‌کند.',()=>button(p,'اعلام دریافت').click());await s(button(p,'شروع یا ادامه کار'),'پس از تأیید دریافت، دکمه شروع کار فعال می‌شود.');});
await capture('09','worker','dashboard',async(p,s,o)=>{await o('received');await s(button(p,'شروع یا ادامه کار'),'برای آغاز اجرای دستور، این دکمه را بزنید.',()=>button(p,'شروع یا ادامه کار').click());await s(button(p,'ثبت گزارش پیشرفت'),'اکنون امکان ثبت گزارش پیشرفت فراهم شده است.');});
await capture('10','worker','dashboard',async(p,s,o)=>{await o('progress');await s(p.locator('#management-note'),'گزارش مرحله‌ای و کار انجام شده را بنویسید.',()=>p.locator('#management-note').fill('بازبینی اولیه انجام شد.'));await s(p.locator('#management-progress'),'درصد پیشرفت واقعی را بین صفر و نود و نه وارد کنید.',()=>p.locator('#management-progress').fill('60'));await s(button(p,'ثبت گزارش پیشرفت'),'ثبت گزارش را بزنید؛ سابقه آن در تاریخچه محفوظ است.',()=>button(p,'ثبت گزارش پیشرفت').click());});
await capture('11','worker','dashboard',async(p,s,o)=>{await o('blocked');await s(p.locator('#management-note'),'علت واقعی مانع را در گزارش ثبت کنید.',()=>p.locator('#management-note').fill('منتظر قطعه آزمایشی هستیم.'));await s(button(p,'اعلام مانع'),'اعلام مانع برای مشخص شدن نیاز به پیگیری مدیر است.',()=>button(p,'اعلام مانع').click());await s(button(p,'شروع یا ادامه کار'),'پس از رفع مانع می‌توانید اجرای کار را ادامه دهید.');});
await capture('12','worker','dashboard',async(p,s,o)=>{await o('evidence');await s(p.locator('input[type=file]').last(),'مستند نمونه را با فرمت مجاز انتخاب کنید.',()=>p.locator('input[type=file]').last().setInputFiles({name:'evidence-demo.txt',mimeType:'text/plain',buffer:Buffer.from('Synthetic evidence only')}));await s(button(p,'ثبت مستند'),'ثبت مستند را بزنید؛ فایل فقط برای افراد مجاز قابل دسترسی است.',()=>button(p,'ثبت مستند').click());await s(p.getByText('evidence-demo.txt',{exact:true}).first(),'نام فایل ثبت شده در فهرست مستندات دیده می‌شود.');});
await capture('13','worker','dashboard',async(p,s,o)=>{await o('checklist');await s(p.locator('#management-note'),'نتیجه انجام مورد چک لیست را در گزارش بنویسید.',()=>p.locator('#management-note').fill('بازبینی شد.'));await s(button(p,'تکمیل با گزارش بالا'),'مورد چک لیست را تکمیل کنید.',()=>button(p,'تکمیل با گزارش بالا').click());await s(p.getByText(/تکمیل‌شده: بازبینی شد/).first(),'نتیجه تکمیل کنار مورد ثبت و حفظ می‌شود.');});
await capture('14','subworker','dashboard',async(p,s)=>{await s(h(p,'زیرکارهای ارجاع‌شده به من'),'زیرکارهای ارجاع شده به شما در کارتابل مستقل دیده می‌شوند.');await s(p.locator('input[placeholder="نتیجه انجام"]').first(),'نتیجه زیرکار را بنویسید.',()=>p.locator('input[placeholder="نتیجه انجام"]').first().fill('نتیجه نمونه ثبت شد.'));await s(button(p,'ثبت نتیجه'),'با ثبت نتیجه، زیرکار تکمیل می‌شود؛ دستور مادر هنوز نیازمند تأیید است.',()=>button(p,'ثبت نتیجه').click());});
await capture('15','worker','dashboard',async(p,s,o)=>{await o('extension');await s(p.locator('#management-note'),'دلیل واقعی نیاز به زمان بیشتر را بنویسید.',()=>p.locator('#management-note').fill('برای تکمیل مستند زمان بیشتری لازم است.'));await s(wire(p,'newDue'),'مهلت پیشنهادی را به تاریخ شمسی و ساعت تهران وارد کنید.',()=>wire(p,'newDue').fill(due()));const event=p.locator('li').filter({hasText:'درخواست تمدید'}).filter({hasText:'برای تکمیل مستند زمان بیشتری لازم است.'});await s(button(p,'درخواست تمدید'),'درخواست تمدید را ثبت کنید.',()=>button(p,'درخواست تمدید').click(),()=>event.waitFor({state:'visible',timeout:15000}));await s(event,'درخواست در تاریخچه ثبت شد. تغییر مهلت به تصمیم مدیر وابسته است.');});
await capture('16','worker','dashboard',async(p,s,o)=>{await o('submit');await s(p.locator('#management-note'),'گزارش پایانی را با نتیجه واقعی بنویسید.',()=>p.locator('#management-note').fill('کار نمونه تکمیل و نتیجه تحویل شد.'));await s(button(p,'ارسال گزارش برای بررسی'),'گزارش را برای بررسی مدیر بفرستید.',()=>button(p,'ارسال گزارش برای بررسی').click());await s(p.getByText(/وضعیت:.*منتظر بررسی/).first(),'دستور منتظر بررسی است، نه مختومه.');});
await capture('17','chair','dashboard',async(p,s,o)=>{await o('return');await s(p.locator('#management-note'),'اگر گزارش ناقص است، دلیل اصلاح را روشن بنویسید.',()=>p.locator('#management-note').fill('مستند نمونه تکمیل شود.'));await s(button(p,'بازگشت برای اصلاح'),'دستور را با حفظ تمام سابقه برای اصلاح بازگردانید.',()=>button(p,'بازگشت برای اصلاح').click());});
await capture('18','chair','dashboard',async(p,s,o)=>{await o('close');await s(p.locator('#management-note'),'پس از بررسی نهایی، نتیجه بررسی خود را ثبت کنید.',()=>p.locator('#management-note').fill('خروجی نمونه تأیید شد.'));await s(button(p,'تأیید نهایی'),'فقط صادرکننده مجاز می‌تواند دستور خودش را مختومه کند.',()=>button(p,'تأیید نهایی').click());await s(p.getByText(/وضعیت:.*تأیید و مختومه/).first(),'وضعیت نهایی ثبت شده و سابقه دستور محفوظ است.');});
await capture('19','chair','dashboard',async(p,s)=>{await s(h(p,'نرخ تکمیل در موعد'),'نرخ انجام به موقع در بازه انتخابی محاسبه می‌شود.');await s(p.getByText('اکسل',{exact:true}).first(),'خروجی اکسل همان داده‌های فیلتر شده و مجاز را ارائه می‌دهد.');await s(p.getByText('چاپ / PDF',{exact:true}).first(),'نسخه چاپی گزارش را از این قسمت دریافت کنید.');});
await capture('20','chair','assistant',async(p,s)=>{await s(wire(p,'company'),'سازمان مورد نظر را انتخاب کنید.',()=>choose(p,'company',fixture.company));await s(wire(p,'question'),'از دبیر هوشمند درباره کارهای معوق سؤال کنید.',()=>wire(p,'question').fill('چه کارهایی عقب افتاده؟'));await s(button(p,'دریافت گزارش'),'دریافت گزارش را بزنید؛ تحلیل هوش مصنوعی اختیاری است.',()=>button(p,'دریافت گزارش').click());await s(h(p,'گزارش مستند و قابل پیگیری'),'آمار و شناسه دستور از اطلاعات واقعی و محدوده مجاز شما می‌آید.');});
await capture('21','dev','setup',async(p,s)=>{await s(wire(p,'company'),'ابتدا سازمان را انتخاب کنید.',()=>choose(p,'company',fixture.company));await s(wire(p,'role'),'نقش اختصاصی هر کاربر را تعیین کنید؛ مدیر سیستم خودکار مدیر دستور نیست.');await s(wire(p,'ai.is_enabled'),'تحلیل مدل به طور پیش فرض خاموش است؛ فقط آمار بی نام ارسال می‌شود.');await s(wire(p,'ai.daily_limit'),'سقف مصرف روزانه را تنظیم کنید.');});
await capture('22','dev','setup',async(p,s)=>{await s(wire(p,'company'),'سازمان را انتخاب کنید.',()=>choose(p,'company',fixture.company));await s(wire(p,'reminders.is_enabled'),'پیگیری خودکار را تنها پس از راه اندازی کانال‌ها فعال کنید.');await s(wire(p,'reminders.push_enabled'),'پوش برای دستگاه‌های ثبت شده و مجاز است.');await s(wire(p,'reminders.escalation_hours'),'ساعات سکوت و زمان تشدید پیگیری را تعیین کنید.');});
await capture('23','worker','reports',async(p,s)=>{await s(h(p,'رضایت دریافت پیامک'),'پس از احراز مالکیت شماره همراه، شخص کاربر باید رضایت ارسال پیامک را ثبت کند.');await s(button(p,'فعال کردن'),'برای ثبت رضایت این دکمه را انتخاب کنید.',()=>button(p,'فعال کردن').click());await s(button(p,'لغو رضایت'),'با لغو رضایت، پیامک‌های بعدی متوقف خواهند شد.');});
await capture('24','dev','setup',async(p,s)=>{await s(wire(p,'company'),'سازمان را انتخاب کنید؛ هر سازمان بازوی اختصاصی خودش را دارد.',()=>choose(p,'company',fixture.company));await s(wire(p,'baleToken'),'در بله از بازوی پدر توکن اختصاصی بگیرید و فقط در همین فیلد امن وارد کنید.');await s(button(p,'ثبت تنظیم بازو'),'توکن را ابتدا با بازوی خاموش ذخیره کنید.');await s(button(p,'آزمون اتصال بازو'),'آزمون اتصال هویت بازو و وب هوک را بدون ارسال پیام بررسی می‌کند.');await s(wire(p,'baleEnabled'),'پس از آزمون موفق، بازو را فعال کنید. در این فیلم تماس واقعی نداریم.');await s(wire(p,'baleDetails'),'نمایش جزئیات غیرمحرمانه فقط با اجازه سازمان و رضایت هر کاربر فعال می‌شود.');});
await capture('25','chair','reports',async(p,s)=>{await s(h(p,'اتصال حساب شخصی به بازوی بله'),'از حساب خودتان کد اتصال یک بار مصرف بسازید و فقط در گفتگوی خصوصی بازو ارسال کنید.');await s(button(p,'تأیید اتصال'),'پس از دریافت پیام بازو، مالکیت اتصال را دوباره در پنل تأیید کنید.',()=>button(p,'تأیید اتصال').click());await s(button(p,'لغو اتصال'),'هر زمان بخواهید اتصال را لغو کنید. در گفتگوی خصوصی بازو، فرمان گزارش، فهرست دستورها و ثبت با کد تأیید قابل استفاده است.');});
await capture('26','chair','reports',async(p,s)=>{await s(wire(p,'company'),'برای برنامه گزارش، سازمان را انتخاب کنید.',()=>choose(p,'company',fixture.company));await s(wire(p,'form.focus'),'نوع گزارش را انتخاب کنید؛ برای نمونه دستورهای معوق.',()=>wire(p,'form.focus').selectOption('overdue'));await s(wire(p,'form.department_id'),'در صورت نیاز گزارش را به واحد یا مسئول مجاز محدود کنید.');await s(wire(p,'form.frequency'),'تناوب روزانه، هفتگی یا ماهانه شمسی و زمان را تنظیم کنید.');await s(wire(p,'form.include_ai'),'تحلیل اختیاری هوش مصنوعی را پس از سیاست سازمان انتخاب کنید.');await s(wire(p,'form.bale_enabled'),'ارسال گزارش در بله فقط با رضایت مستقل و اتصال تأیید شده فعال می‌شود.');await s(wire(p,'form.name'),'نام برنامه گزارش را وارد کنید.',()=>wire(p,'form.name').fill('گزارش نمونه برای مدیر'));await s(wire(p,'recipient'),'برای پیشنهاد به مدیر دیگر، گیرنده را انتخاب کنید.',()=>choose(p,'recipient',fixture.users.manager));await s(button(p,'پیشنهاد به مدیر'),'پیشنهاد را ثبت کنید. پیام خارجی ارسال نمی‌شود.',()=>button(p,'پیشنهاد به مدیر').click(),()=>h(p,'پیشنهادهای اخیر ارسال‌شده').waitFor({state:'visible',timeout:15000}));await p.goto(base+'/__secretariat_capture/manager/'+fixture.nonce,{waitUntil:'domcontentloaded'});await p.goto(base+url.reports,{waitUntil:'domcontentloaded'});await s(button(p,'پذیرش و فعال‌سازی'),'در حساب گیرنده، پیشنهاد را بررسی و برنامه داخلی را فعال کنید.',()=>button(p,'پذیرش و فعال‌سازی').click(),()=>h(p,'پیشنهاد در انتظار پاسخ ندارید.').waitFor({state:'visible',timeout:15000}));await s(p.getByText('گزارش نمونه برای مدیر',{exact:true}).last(),'برنامه فقط با دسترسی گیرنده فعال است؛ بله و تحلیل هوش مصنوعی جداگانه تنظیم می‌شوند.');});
for (const width of [390,768,1440]) {
 try{
  delete states.chair;
  const c=await browser.newContext({storageState:await login('chair'),viewport:{width,height:width===390?844:900}});
  const pg=await c.newPage();await pg.goto(base+url.dashboard,{waitUntil:'domcontentloaded'});await pg.waitForTimeout(700);
  if(!pg.url().includes(url.dashboard))throw Error('Dashboard redirect '+new URL(pg.url()).pathname);
  await pg.getByText('مرکز کنترل دستورات مدیریت',{exact:true}).first().waitFor({state:'visible',timeout:15000});
  await pg.screenshot({path:path.join(out,'qa-dashboard-'+width+'.png')});
  const diff=await pg.evaluate(()=>document.documentElement.scrollWidth-innerWidth);
  console.log('QA mobile overflow',width,diff);
  await c.close();
 }catch(e){console.log('QA screenshot error',width,String(e).slice(0,200));process.exitCode=1;}
}
// Verify actual media playback for the assets already installed on the candidate.
const mediaVerified=new Set();let mediaFailures=0;
for(const role of ['chair','dev']){
 delete states[role];
 const ctx=await browser.newContext({storageState:await login(role),viewport:{width:1280,height:720}});
 const pg=await ctx.newPage();const response=await pg.goto(base+url.training,{waitUntil:'domcontentloaded'});
 await pg.waitForTimeout(1200);
 const mediaCount=await pg.locator('video').count();console.log('MEDIA_PAGE',role,response?.status(),new URL(pg.url()).pathname,mediaCount,(await pg.locator('body').innerText()).slice(0,500));
 if(!response?.ok() || !pg.url().includes(url.training) || mediaCount===0){mediaFailures++;await ctx.close();continue;}
 for(const video of await pg.locator('video').all()){
  const src=await video.locator('source').getAttribute('src');const id=src?.match(/training\/(\d{2})\/mp4/)?.[1];
  if(!id){mediaFailures++;console.log('MEDIA_SRC_INVALID',src);continue;}if(mediaVerified.has(id))continue;
  try {
   const result=await video.evaluate(async el=>{
    const timeout=(promise)=>Promise.race([promise,new Promise((_,reject)=>setTimeout(()=>reject(Error('media timeout')),10000))]);
    el.muted=true;
    await timeout(el.play());await new Promise(r=>setTimeout(r,150));
    if(el.paused||!Number.isFinite(el.duration)||el.duration<4)throw Error('playback failed');
    const duration=el.duration;el.pause();
    const seek=new Promise((res,rej)=>{el.addEventListener('seeked',res,{once:true});el.addEventListener('error',rej,{once:true});});el.currentTime=duration/2;await timeout(seek);
    const track=el.querySelector('track');const response=await fetch(track.src,{credentials:'same-origin'});if(!response.ok||!(await response.text()).startsWith('WEBVTT'))throw Error('caption failed');
    return {duration,current:el.currentTime,codec:el.canPlayType('video/mp4')};
   });
   console.log('MEDIA_PLAYBACK',id,JSON.stringify(result));mediaVerified.add(id);
  }catch(e){mediaFailures++;console.log('MEDIA_FAILURE',id,String(e).slice(0,200));}
 }
 await ctx.close();
}
console.log('MEDIA_VERIFIED',mediaVerified.size,'FAILURES',mediaFailures);
if(mediaVerified.size!==26||mediaFailures)process.exitCode=1;
await browser.close();
const passed=results.filter(r=>r.status==='passed').length;
console.log('CAPTURE_RESULT',passed,'of',results.length);
if(passed<results.length) process.exitCode=1;
