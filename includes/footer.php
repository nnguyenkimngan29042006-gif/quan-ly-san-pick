</main>
<footer class="app-footer py-3">
    <div class="container-fluid px-3 px-lg-4 small text-muted footer-inner"><span>© <?= date('Y') ?> · <?= e(APP_NAME) ?></span><a href="tel:0368667983">Hotline tư vấn · 0368 667 983</a></div>
</footer>
</div>
<?php if ($user): ?></div><?php endif; ?>
<?php if ($user && in_array($role, ['customer', 'admin'], true)): ?>
<div class="ph-chat" id="phChat" data-role="<?= e($role) ?>" data-csrf="<?= e(csrf_token()) ?>" data-user-id="<?= (int)$user['id'] ?>">
    <button type="button" class="ph-chat-launch" id="phChatLaunch" aria-label="<?= $role === 'admin' ? 'Mở hộp thư khách hàng' : 'Chat trực tiếp với quản trị viên' ?>" title="<?= $role === 'admin' ? 'Tin nhắn khách hàng' : 'Chat với quản trị viên' ?>" aria-expanded="false" aria-controls="phChatPanel">
        <svg class="ph-chat-launch-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5.5h16a1.5 1.5 0 0 1 1.5 1.5v10a1.5 1.5 0 0 1-1.5 1.5H4A1.5 1.5 0 0 1 2.5 17V7A1.5 1.5 0 0 1 4 5.5Z"/><path d="m3.5 7 8.5 6 8.5-6"/></svg>
        <span class="ph-chat-unread" id="phChatCount" hidden>!</span>
    </button>
    <section class="ph-chat-panel" id="phChatPanel" hidden aria-label="Trò chuyện PickleHub">
        <header class="ph-chat-head">
            <div><strong><?= $role === 'admin' ? 'Hộp thư khách hàng' : 'Trò chuyện với PickleHub' ?></strong><small><?= $role === 'admin' ? 'Phản hồi trực tiếp khách hàng' : 'Tin nhắn được gửi trực tiếp đến quản trị viên' ?></small></div>
            <button type="button" id="phChatClose" class="ph-chat-close" aria-label="Đóng">×</button>
        </header>
        <?php if ($role === 'admin'): ?>
        <div class="ph-chat-admin-layout">
            <aside class="ph-chat-threads" id="phChatThreads"><div class="ph-chat-empty">Đang tải hội thoại…</div></aside>
            <div class="ph-chat-main"><div class="ph-chat-messages" id="phChatMessages"><div class="ph-chat-empty">Chọn khách hàng để xem tin nhắn.</div></div>
                <form class="ph-chat-compose" id="phChatForm"><input type="text" id="phChatInput" maxlength="2000" placeholder="Nhập tin nhắn trả lời…" autocomplete="off" disabled><button type="submit" id="phChatSend" disabled>Gửi</button></form></div>
        </div>
        <?php else: ?>
        <div class="ph-chat-messages ph-chat-customer-messages" id="phChatMessages"><div class="ph-chat-welcome">Xin chào <?= e($user['full_name'] ?? 'bạn') ?>! Bạn cần PickleHub hỗ trợ vấn đề gì? Hãy gửi tin nhắn tại đây, quản trị viên sẽ phản hồi trực tiếp.</div></div>
        <form class="ph-chat-compose" id="phChatForm"><input type="text" id="phChatInput" maxlength="2000" placeholder="Nhập tin nhắn của bạn…" autocomplete="off"><button type="submit" id="phChatSend">Gửi</button></form>
        <?php endif; ?>
        <div class="ph-chat-status" id="phChatStatus" aria-live="polite">Tin nhắn được cập nhật tự động.</div>
    </section>
</div>
<style>
/* Chat is a compact floating launcher; the conversation panel is created only after click. */
.ph-chat{position:fixed;right:18px;bottom:18px;z-index:1200;font-family:inherit;color:#143541}
.ph-chat-launch{position:relative;display:grid;place-items:center;width:54px;height:54px;min-width:54px;padding:0;border:1px solid #d7ff00;border-radius:50%;background:linear-gradient(145deg,#e3ff36,#b9ed00);color:#082d38;box-shadow:0 7px 22px #001b2b44;cursor:pointer;transition:transform .16s ease,box-shadow .16s ease}
.ph-chat-launch:hover{transform:translateY(-2px);box-shadow:0 10px 26px #001b2b55}
.ph-chat-launch:focus-visible{outline:3px solid #0b8d66;outline-offset:3px}
.ph-chat-launch-icon{display:block;width:23px;height:23px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.ph-chat-unread{position:absolute;top:-3px;right:-3px;display:grid;place-items:center;width:18px;height:18px;border:2px solid #fff;border-radius:50%;background:#e53935;color:#fff;font-size:10px;font-weight:900}
.ph-chat-panel{width:min(590px,calc(100vw - 28px));height:min(570px,calc(100dvh - 92px));min-height:300px;margin-bottom:10px;overflow:hidden;border:1px solid #cfe1e4;border-radius:19px;background:#fff;box-shadow:0 18px 55px #001c2c55;display:flex;flex-direction:column}
.ph-chat-panel[hidden]{display:none!important}
.ph-chat-head{display:flex;align-items:center;justify-content:space-between;flex:0 0 auto;padding:14px 17px;background:linear-gradient(105deg,#052b3a,#075044);color:#fff;border-bottom:3px solid #d7ff00}
.ph-chat-head strong{display:block;font-size:16px}.ph-chat-head small{display:block;margin-top:3px;color:#c6dce0;font-size:12px}
.ph-chat-close{width:34px;height:34px;border:0;border-radius:9px;background:#ffffff18;color:#fff;font-size:25px;line-height:1}
.ph-chat-messages{flex:1 1 auto;min-height:0;overflow-y:auto;overscroll-behavior:contain;padding:15px;background:#f4f8f6;display:flex;flex-direction:column;gap:9px}
.ph-chat-welcome,.ph-chat-empty{padding:13px;border-radius:12px;background:#eaf4ee;color:#36525a;font-size:13px;line-height:1.5}.ph-chat-empty{text-align:center;margin:12px 5px}
.ph-chat-bubble{max-width:84%;padding:9px 12px;border-radius:13px;background:#fff;border:1px solid #dce8e5;box-shadow:0 2px 7px #0a30400a;align-self:flex-start;overflow-wrap:anywhere}.ph-chat-bubble.mine{align-self:flex-end;background:#e7f8bd;border-color:#d1ed91}
.ph-chat-bubble .ph-chat-sender{font-size:10px;font-weight:800;color:#08734f;margin-bottom:3px}.ph-chat-bubble p{margin:0;color:#193944;font-size:13px;white-space:pre-wrap}.ph-chat-bubble time{display:block;margin-top:4px;text-align:right;color:#829197;font-size:10px}
.ph-chat-compose{display:flex;flex:0 0 auto;gap:8px;padding:11px;border-top:1px solid #e2ebea;background:#fff}.ph-chat-compose input{flex:1;min-width:0;border:1px solid #cbdcde;border-radius:10px;padding:10px 12px;color:#173b47;outline:none}.ph-chat-compose input:focus{border-color:#0c9569;box-shadow:0 0 0 3px #0c95691a}.ph-chat-compose button{border:0;border-radius:10px;padding:0 18px;background:#087b58;color:#fff;font-weight:800}.ph-chat-compose button:disabled{opacity:.5;cursor:not-allowed}
.ph-chat-status{flex:0 0 auto;padding:5px 12px 8px;color:#7b8c90;background:#fff;font-size:10px}
.ph-chat-admin-layout{display:grid;grid-template-columns:180px minmax(0,1fr);flex:1 1 auto;min-height:0;overflow:hidden}.ph-chat-threads{overflow-y:auto;min-height:0;border-right:1px solid #e0e9e8;background:#f7faf8}.ph-chat-thread{display:block;width:100%;padding:11px;text-align:left;border:0;border-bottom:1px solid #e5edeb;background:transparent;color:#173b47}.ph-chat-thread.active{background:#e8f7d2;border-left:3px solid #a8d900}.ph-chat-thread strong,.ph-chat-thread small{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.ph-chat-thread strong{font-size:12px}.ph-chat-thread small{margin-top:3px;color:#6c7e82;font-size:10px}.ph-chat-main{display:flex;flex-direction:column;min-height:0;min-width:0}.ph-chat-main .ph-chat-messages{min-height:0}.ph-chat-admin-layout .ph-chat-compose{padding:8px}.ph-chat-admin-layout .ph-chat-compose button{padding:0 12px}
@media(max-width:520px){.ph-chat{right:12px;bottom:12px}.ph-chat-launch{width:50px;height:50px;min-width:50px}.ph-chat-panel{width:calc(100vw - 24px);height:min(560px,calc(100dvh - 82px));min-height:270px}.ph-chat-admin-layout{grid-template-columns:105px minmax(0,1fr)}.ph-chat-thread{padding:9px 7px}.ph-chat-thread strong{font-size:11px}.ph-chat-compose{padding:8px}.ph-chat-compose button{padding:0 12px}}
</style>
<script>
document.addEventListener('DOMContentLoaded',()=>{
 const root=document.getElementById('phChat'); if(!root)return;
 const role=root.dataset.role, csrf=root.dataset.csrf; window.PH_CHAT_USER_ID=Number(root.dataset.userId); const launch=document.getElementById('phChatLaunch'), panel=document.getElementById('phChatPanel'), close=document.getElementById('phChatClose'), messages=document.getElementById('phChatMessages'), threads=document.getElementById('phChatThreads'), form=document.getElementById('phChatForm'), input=document.getElementById('phChatInput'), send=document.getElementById('phChatSend'), status=document.getElementById('phChatStatus');
 let selectedId=null,lastSignature='',poller=null;
 const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 async function api(url,options={}){const r=await fetch(url,{credentials:'same-origin',cache:'no-store',...options});let d;try{d=await r.json()}catch(e){throw new Error('Máy chủ trả về dữ liệu không hợp lệ.')}if(!r.ok||!d.ok)throw new Error(d.message||'Không thể kết nối.');return d}
 function renderMessages(items){const sig=items.map(x=>x.id).join(',');if(sig===lastSignature)return;lastSignature=sig;messages.innerHTML='';if(!items.length){messages.innerHTML='<div class="ph-chat-empty">Chưa có tin nhắn. Hãy gửi lời nhắn đầu tiên nhé.</div>';return}items.forEach(m=>{const mine=Number(m.sender_user_id)===Number(window.PH_CHAT_USER_ID);const el=document.createElement('div');el.className='ph-chat-bubble'+(mine?' mine':'');el.innerHTML='<div class="ph-chat-sender">'+esc(m.sender_name)+'</div><p>'+esc(m.message)+'</p><time>'+esc(m.sent_at)+'</time>';messages.appendChild(el)});messages.scrollTop=messages.scrollHeight}
 async function loadMessages(){if(role==='admin'&&!selectedId)return;const url='chat_api.php?action=messages'+(role==='admin'?'&conversation_id='+encodeURIComponent(selectedId):'');const d=await api(url);renderMessages(d.messages||[])}
 async function loadThreads(){if(role!=='admin')return;const d=await api('chat_api.php?action=threads');const list=d.threads||[];if(!list.length){threads.innerHTML='<div class="ph-chat-empty">Chưa có khách hàng nhắn tin.</div>';selectedId=null;input.disabled=send.disabled=true;messages.innerHTML='<div class="ph-chat-empty">Tin nhắn của khách hàng sẽ xuất hiện tại đây.</div>';return}threads.innerHTML='';list.forEach(t=>{const b=document.createElement('button');b.type='button';b.className='ph-chat-thread'+(Number(selectedId)===Number(t.id)?' active':'');b.innerHTML='<strong>'+esc(t.full_name)+'</strong><small>'+esc(t.last_message||'Chưa có tin nhắn')+'</small>';b.addEventListener('click',()=>{selectedId=Number(t.id);lastSignature='';input.disabled=send.disabled=false;loadThreads();loadMessages().catch(showError)});threads.appendChild(b)});if(!selectedId||!list.some(t=>Number(t.id)===Number(selectedId))){selectedId=Number(list[0].id);input.disabled=send.disabled=false;loadThreads();loadMessages().catch(showError)}}
 function showError(e){status.textContent=e.message||'Có lỗi xảy ra.'}
 launch.addEventListener('click',async()=>{const open=panel.hidden;panel.hidden=!open;launch.setAttribute('aria-expanded',String(open));if(open){try{if(role==='admin')await loadThreads();else await loadMessages();}catch(e){showError(e)}if(poller)clearInterval(poller);poller=setInterval(async()=>{try{if(role==='admin'){await loadThreads();if(selectedId)await loadMessages()}else await loadMessages()}catch(e){showError(e)}},4500)}else if(poller)clearInterval(poller)});
 close.addEventListener('click',()=>{panel.hidden=true;launch.setAttribute('aria-expanded','false');if(poller)clearInterval(poller)});
 form.addEventListener('submit',async e=>{e.preventDefault();const message=input.value.trim();if(!message)return;if(role==='admin'&&!selectedId){showError('Hãy chọn một khách hàng trước.');return}send.disabled=true;try{const body=new URLSearchParams({_csrf:csrf,action:'send',message,conversation_id:selectedId||''});const d=await api('chat_api.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body});selectedId=d.conversation_id;input.value='';lastSignature='';if(role==='admin')await loadThreads();await loadMessages();status.textContent='Đã gửi tin nhắn.';input.focus()}catch(e){showError(e)}finally{send.disabled=role==='admin'&&!selectedId}});
});
</script>
<?php endif; ?>

<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/js/sports-campaign.js?v=<?= (int) filemtime(__DIR__ . '/../assets/js/sports-campaign.js') ?>" defer></script>
<script src="assets/js/booking-hold.js?v=<?= (int) filemtime(__DIR__ . '/../assets/js/booking-hold.js') ?>" defer></script>
<?php if ($user): ?>
<script>
(function () {
    const openButton = document.querySelector('[data-sidebar-open]');
    const sidebar = document.getElementById('appSidebar');
    if (!openButton || !sidebar) return;
    const closeButtons = document.querySelectorAll('[data-sidebar-close]');
    function setOpen(open) {
        document.body.classList.toggle('sidebar-open', open);
        openButton.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) sidebar.querySelector('a')?.focus();
        else openButton.focus();
    }
    openButton.addEventListener('click', () => setOpen(true));
    closeButtons.forEach(button => button.addEventListener('click', () => setOpen(false)));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && document.body.classList.contains('sidebar-open')) setOpen(false);
    });
    window.addEventListener('resize', () => {
        if (window.innerWidth >= 992 && document.body.classList.contains('sidebar-open')) setOpen(false);
    });
})();
</script>
<?php endif; ?>
</body>
</html>
