// Global helper: only allow inner scrolling when content overflows.
(function(){
	function updateContainers(){
		// Broaden selector to catch nested page-content instances as well.
		const els = document.querySelectorAll('.mobile-wrapper .page-content, .mobile-wrapper .dashboard-content, .mobile-wrapper .container');
		els.forEach(el => {
			if (!el) return;
			// allow browser to compute sizes
			el.style.overflowY = 'auto';
			// If this content contains a history list (manage view), always allow scrolling
			if (el.querySelector && el.querySelector('.history-list')) {
				el.style.overflowY = 'auto';
				el.style.boxSizing = 'border-box';
				// ensure the inner container has a constrained max-height so it can scroll
				try { el.style.maxHeight = 'calc(100vh - 140px)'; } catch(e) {}
				return;
			}
			requestAnimationFrame(() => {
				try {
					if (el.scrollHeight <= el.clientHeight) {
						el.style.overflowY = 'hidden';
					} else {
						el.style.overflowY = 'auto';
					}
				} catch (e) {
					// ignore if element isn't ready
				}
			});
		});
	}

	let deb;
	window.addEventListener('resize', () => { clearTimeout(deb); deb = setTimeout(updateContainers, 120); });
	document.addEventListener('DOMContentLoaded', updateContainers);

	// Also call once immediately in case DOMContentLoaded already fired
	setTimeout(updateContainers, 30);

	// watch for DOM changes that could change height (simple debounce)
	const mo = new MutationObserver(() => { clearTimeout(deb); deb = setTimeout(updateContainers, 120); });
	mo.observe(document.body, { childList: true, subtree: true, characterData: true });
})();

// Intercept logout links and show custom confirmation modal
(function(){
	function initLogoutConfirm(){
		document.querySelectorAll('a[href="logout.php"], .logout-btn').forEach(function(el){
			el.addEventListener('click', function(ev){
				ev.preventDefault();
				
				// Create modal backdrop
				var backdrop = document.createElement('div');
				backdrop.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.4);display:flex;align-items:center;justify-content:center;z-index:9999;';
				
				// Create modal dialog
				var modal = document.createElement('div');
				modal.style.cssText = 'background:white;border-radius:16px;padding:32px;max-width:360px;box-shadow:0 20px 60px rgba(0,0,0,0.2);text-align:center;';
				
				// Modal title
				var title = document.createElement('h2');
				title.textContent = 'Confirm Logout?';
				title.style.cssText = 'margin:0 0 12px 0;font-size:20px;font-weight:600;color:#333;font-family:inherit;';
				
				// Modal message
				var message = document.createElement('p');
				message.textContent = 'Are you sure you want to log out?';
				message.style.cssText = 'margin:0 0 28px 0;color:#666;font-size:14px;line-height:1.5;font-family:inherit;';
				
				// Button container
				var btnContainer = document.createElement('div');
				btnContainer.style.cssText = 'display:flex;gap:12px;justify-content:center;';
				
				// Cancel button
				var cancelBtn = document.createElement('button');
				cancelBtn.textContent = 'Cancel';
				cancelBtn.style.cssText = 'padding:12px 32px;border:1px solid #e0e0e0;background:#f5f5f5;border-radius:8px;cursor:pointer;font-size:14px;font-weight:500;color:#333;transition:all 0.2s;font-family:inherit;min-width:140px;';
				cancelBtn.onmouseover = function(){ this.style.background = '#ebebeb'; };
				cancelBtn.onmouseout = function(){ this.style.background = '#f5f5f5'; };
				cancelBtn.onclick = function(){ backdrop.remove(); };
				
				// Log Out button (red)
				var logoutBtn = document.createElement('button');
				logoutBtn.textContent = 'Log Out';
				logoutBtn.style.cssText = 'padding:12px 32px;background:#E74C3C;color:white;border:none;border-radius:8px;cursor:pointer;font-size:14px;font-weight:500;transition:all 0.2s;font-family:inherit;min-width:140px;';
				logoutBtn.onmouseover = function(){ this.style.background = '#C0392B'; };
				logoutBtn.onmouseout = function(){ this.style.background = '#E74C3C'; };
				logoutBtn.onclick = function(){ 
					backdrop.remove();
					setTimeout(function(){ window.location.href = 'logout.php'; }, 100);
				};
				
				// Assemble modal
				btnContainer.appendChild(cancelBtn);
				btnContainer.appendChild(logoutBtn);
				modal.appendChild(title);
				modal.appendChild(message);
				modal.appendChild(btnContainer);
				backdrop.appendChild(modal);
				document.body.appendChild(backdrop);
			});
		});
	}
	document.addEventListener('DOMContentLoaded', initLogoutConfirm);
	setTimeout(initLogoutConfirm, 50);
})();

// Auto-highlight bottom navigator based on current path
(function(){
	function setActiveNav(){
		try{
			var path = window.location.pathname.split('/').pop() || 'dashboard.php';
			document.querySelectorAll('nav.bottom-nav a.nav-item').forEach(function(a){
				var href = (a.getAttribute('href') || '').split('/').pop();
				if (href === path || (href === '' && path === 'dashboard.php')) {
					a.classList.add('active');
				} else {
					a.classList.remove('active');
				}
			});
		}catch(e){}
	}
	document.addEventListener('DOMContentLoaded', setActiveNav);
	// also run on load in case DOMContentLoaded already fired
	setTimeout(setActiveNav, 50);
})();

// Load more locations (on pages that have the history list)
(function(){
	const btn = document.getElementById('loadMoreBtn');
	if (!btn) return;
	btn.addEventListener('click', function(){
		const offset = parseInt(this.getAttribute('data-offset') || '0', 10);
		this.disabled = true; this.textContent = 'Loading...';
		fetch('location.php?fetch_locations=1&ajax=1&offset=' + offset).then(r => r.json()).then(j => {
			if (!j || !j.success) { alert('Could not load more'); btn.disabled = false; btn.textContent = 'Load more'; return; }
			const list = document.getElementById('historyList');
			if (list) list.insertAdjacentHTML('beforeend', j.html);
			btn.setAttribute('data-offset', j.nextOffset);
			if (!j.hasMore) { btn.remove(); }
			// re-wire newly added buttons (edit/delete forms)
			// simple: call the global small init - here we re-run handlers used on page
			setTimeout(()=> { window.dispatchEvent(new Event('resize')); }, 60);
		}).catch(()=>{ alert('Load failed'); btn.disabled = false; btn.textContent = 'Load more'; });
	});
})();

// Update bottom pill with bottle status and temperature (if on dashboard)
(function(){
	function updateBottomPill(){
		const pill = document.querySelector('.bottom-pill');
		if (!pill) return; // not on dashboard
		
		try {
			// Update battery level if available
			const batteryEl = document.getElementById('bottleBattery');
			if (batteryEl && window.hydrationState && window.hydrationState.bottleBattery) {
				batteryEl.textContent = window.hydrationState.bottleBattery;
			}
			
			// Update temperature if available
			const tempEl = document.getElementById('bottleTemp');
			const tempStatusEl = document.getElementById('tempStatus');
			if (tempEl && window.hydrationState && typeof window.hydrationState.temperature !== 'undefined') {
				const temp = window.hydrationState.temperature;
				tempEl.textContent = temp.toFixed(1) + '°C';
				
				// Update status based on temperature ranges
				if (tempStatusEl) {
					const minSafe = window.hydrationState.tempMinSafe || 10;
					const maxSafe = window.hydrationState.tempMaxSafe || 35;
					
					if (temp < minSafe) {
						tempStatusEl.textContent = '❄️ Cold';
						tempStatusEl.style.color = '#4cc1f2';
					} else if (temp > maxSafe) {
						tempStatusEl.textContent = '🔥 Hot';
						tempStatusEl.style.color = '#e74c3c';
					} else {
						tempStatusEl.textContent = '✓ Normal';
						tempStatusEl.style.color = '#2ecc71';
					}
				}
			}
		} catch(e) {
			// silently fail if hydration state not ready
		}
	}
	
	document.addEventListener('DOMContentLoaded', function(){
		updateBottomPill();
		// Update every 30 seconds
		setInterval(updateBottomPill, 30000);
	});
})();

// Realtime clock -- update status bar and dashboard time every second
(function(){
	function pad(n){ return n < 10 ? '0' + n : '' + n; }
	function format12(d){
		var h = d.getHours();
		var m = d.getMinutes();
		var am = h < 12 ? 'AM' : 'PM';
		var hh = h % 12; hh = hh === 0 ? 12 : hh;
		return hh + ':' + pad(m) + ' ' + am;
	}
	function formatStatus(d){
		var h = d.getHours();
		var m = d.getMinutes();
		var hh = h % 12; hh = hh === 0 ? 12 : hh;
		return hh + ':' + pad(m);
	}

	function updateClocks(){
		var now = new Date();
		var statusElems = document.querySelectorAll('.status-bar-left');
		statusElems.forEach(function(el){
			// if element contains a nested .status-time, update that, else set text
			var inner = el.querySelector('.status-time');
			if (inner) inner.textContent = formatStatus(now);
			else el.textContent = formatStatus(now);
		});

		var prog = document.querySelectorAll('.progress-time');
		prog.forEach(function(el){
			var inner = el.querySelector('.progress-time-text');
			if (inner) inner.textContent = format12(now);
			else el.textContent = format12(now);
		});
	}

	document.addEventListener('DOMContentLoaded', function(){
		updateClocks();
		setInterval(updateClocks, 1000);
	});
})();
