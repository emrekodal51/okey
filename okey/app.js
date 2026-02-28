/* ========================================
   OKEY PARTNER - MAIN APPLICATION JS
   v3.0 - Sponsor Venues + Image Upload
   ======================================== */

const API = {
    auth: 'api/auth.php',
    locations: 'api/locations.php',
    tables: 'api/tables.php',
    messages: 'api/messages.php',
    admin: 'api/admin.php'
};

let currentUser = null;
let currentTableId = null;
let messagePollingInterval = null;
let tablePollingInterval = null;
let lastMessageId = 0;
let citiesCache = [];
let allAdminUsers = [];

// ==========================================
// INITIALIZATION
// ==========================================

document.addEventListener('DOMContentLoaded', () => {
    createBackgroundTiles();
    initEventListeners();
    checkAuth();
});

function createBackgroundTiles() {
    const container = document.getElementById('bgTiles');
    const tiles = ['🎴', '🀄', '🃏', '🎲', '🏆', '⭐', '💎', '🎯'];
    for (let i = 0; i < 25; i++) {
        const tile = document.createElement('div');
        tile.className = 'bg-tile';
        tile.textContent = tiles[Math.floor(Math.random() * tiles.length)];
        tile.style.left = Math.random() * 100 + '%';
        tile.style.animationDuration = (15 + Math.random() * 25) + 's';
        tile.style.animationDelay = -(Math.random() * 30) + 's';
        tile.style.fontSize = (18 + Math.random() * 20) + 'px';
        container.appendChild(tile);
    }
}

// ==========================================
// EVENT LISTENERS
// ==========================================

function initEventListeners() {
    // Auth
    document.getElementById('showRegister').addEventListener('click', (e) => {
        e.preventDefault();
        document.getElementById('loginCard').classList.add('hidden');
        document.getElementById('registerCard').classList.remove('hidden');
    });

    document.getElementById('showLogin').addEventListener('click', (e) => {
        e.preventDefault();
        document.getElementById('registerCard').classList.add('hidden');
        document.getElementById('loginCard').classList.remove('hidden');
    });

    document.getElementById('loginForm').addEventListener('submit', handleLogin);
    document.getElementById('registerForm').addEventListener('submit', handleRegister);

    // Navbar
    document.getElementById('btnLogout').addEventListener('click', handleLogout);
    document.getElementById('btnProfile').addEventListener('click', showProfileModal);
    document.getElementById('btnAdmin').addEventListener('click', showAdminScreen);
    document.getElementById('btnBackFromAdmin').addEventListener('click', goToLobby);

    // City/District chaining
    document.getElementById('regCity').addEventListener('change', (e) => {
        loadDistricts(e.target.value, 'regDistrict');
    });

    // Lobby
    document.getElementById('filterCity').addEventListener('change', (e) => {
        loadDistricts(e.target.value, 'filterDistrict');
    });
    document.getElementById('btnFilterApply').addEventListener('click', loadTables);
    document.getElementById('filterGameType').addEventListener('change', loadTables);

    // Create table
    document.getElementById('btnCreateTable').addEventListener('click', showCreateModal);
    document.getElementById('btnCloseCreate').addEventListener('click', hideCreateModal);
    document.getElementById('createTableForm').addEventListener('submit', handleCreateTable);
    document.getElementById('ctCity').addEventListener('change', (e) => {
        loadDistricts(e.target.value, 'ctDistrict');
    });

    // Table detail
    document.getElementById('btnBackLobby').addEventListener('click', goToLobby);
    document.getElementById('btnSendMsg').addEventListener('click', sendMessage);
    document.getElementById('chatInput').addEventListener('keypress', (e) => {
        if (e.key === 'Enter') sendMessage();
    });

    // Profile
    document.getElementById('btnCloseProfile').addEventListener('click', hideProfileModal);
    document.getElementById('avatarInput').addEventListener('change', handleAvatarUpload);

    // Admin venue form
    document.getElementById('adminVenueForm').addEventListener('submit', handleAddVenue);
    document.getElementById('avCity').addEventListener('change', (e) => {
        loadDistricts(e.target.value, 'avDistrict');
    });

    // Venue image upload preview
    document.getElementById('venueImageInput').addEventListener('change', handleVenueImagePreview);
    document.getElementById('venueImageLabel').addEventListener('click', () => {
        document.getElementById('venueImageInput').click();
    });

    // Modal overlay clicks
    document.getElementById('createTableModal').addEventListener('click', (e) => {
        if (e.target === e.currentTarget) hideCreateModal();
    });
    document.getElementById('profileModal').addEventListener('click', (e) => {
        if (e.target === e.currentTarget) hideProfileModal();
    });
    document.getElementById('seatSelectModal').addEventListener('click', (e) => {
        if (e.target === e.currentTarget) hideSeatSelectModal();
    });
}

// ==========================================
// API HELPER
// ==========================================

async function apiCall(url, options = {}) {
    try {
        const res = await fetch(url, options);
        const data = await res.json();
        if (!res.ok) {
            throw new Error(data.error || 'Bir hata oluştu');
        }
        return data;
    } catch (err) {
        if (err.message) throw err;
        throw new Error('Sunucu bağlantı hatası');
    }
}

async function apiPost(url, body) {
    return apiCall(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
    });
}

// ==========================================
// AUTH
// ==========================================

async function checkAuth() {
    try {
        const data = await apiCall(API.auth + '?action=me');
        if (data.loggedIn) {
            currentUser = data.user;
            showLobby();
        } else {
            showAuth();
        }
    } catch {
        showAuth();
    }
}

async function handleLogin(e) {
    e.preventDefault();
    const errEl = document.getElementById('loginError');
    errEl.textContent = '';

    try {
        const data = await apiPost(API.auth + '?action=login', {
            username: document.getElementById('loginUsername').value.trim(),
            password: document.getElementById('loginPassword').value
        });
        currentUser = data.user;
        showLobby();
    } catch (err) {
        errEl.textContent = err.message;
    }
}

async function handleRegister(e) {
    e.preventDefault();
    const errEl = document.getElementById('registerError');
    errEl.textContent = '';

    try {
        const data = await apiPost(API.auth + '?action=register', {
            username: document.getElementById('regUsername').value.trim(),
            password: document.getElementById('regPassword').value,
            gender: document.getElementById('regGender').value,
            age: parseInt(document.getElementById('regAge').value),
            city_id: parseInt(document.getElementById('regCity').value),
            district_id: parseInt(document.getElementById('regDistrict').value) || null
        });
        currentUser = data.user;
        showLobby();
    } catch (err) {
        errEl.textContent = err.message;
    }
}

async function handleLogout() {
    try {
        await apiPost(API.auth + '?action=logout', {});
    } catch { }
    currentUser = null;
    stopPolling();
    showAuth();
}

// ==========================================
// SCREEN NAVIGATION
// ==========================================

function showScreen(screenId) {
    document.querySelectorAll('.screen').forEach(s => s.classList.remove('active'));
    document.getElementById(screenId).classList.add('active');
}

function showAuth() {
    showScreen('authScreen');
    loadCities();
}

function showLobby() {
    showScreen('lobbyScreen');
    stopPolling();
    updateNavbar();
    loadCities();
    loadTables();
    loadSponsorVenues();
}

function goToLobby() {
    stopPolling();
    showLobby();
}

function showAdminScreen() {
    showScreen('adminScreen');
    stopPolling();
    loadCities();
    switchAdminTab('users');
}

// ==========================================
// NAVBAR
// ==========================================

function updateNavbar() {
    if (!currentUser) return;
    document.getElementById('navAvatar').style.backgroundImage = `url('${currentUser.avatar_url}')`;
    document.getElementById('navUsername').textContent = currentUser.username;

    const btnAdmin = document.getElementById('btnAdmin');
    const isAdmin = currentUser.is_admin === true || currentUser.is_admin === 1 || currentUser.is_admin === '1';
    if (isAdmin) {
        btnAdmin.style.display = 'flex';
    } else {
        btnAdmin.style.display = 'none';
    }
}

// ==========================================
// LOCATIONS
// ==========================================

async function loadCities() {
    if (citiesCache.length > 0) {
        populateCitySelects();
        return;
    }
    try {
        citiesCache = await apiCall(API.locations + '?action=cities');
        populateCitySelects();
    } catch { }
}

function populateCitySelects() {
    const selects = ['regCity', 'filterCity', 'ctCity', 'avCity'];
    selects.forEach(id => {
        const el = document.getElementById(id);
        if (!el) return;
        const current = el.value;
        const firstOpt = el.options[0];
        el.innerHTML = '';
        el.appendChild(firstOpt);

        citiesCache.forEach(city => {
            const opt = document.createElement('option');
            opt.value = city.id;
            opt.textContent = city.name;
            el.appendChild(opt);
        });

        if ((id === 'regCity' || id === 'ctCity') && !current) {
            el.value = '57';
            loadDistricts(57, id === 'regCity' ? 'regDistrict' : 'ctDistrict', true);
        } else if (current) {
            el.value = current;
        }
    });
}

async function loadDistricts(cityId, selectId, selectMerkez = false) {
    const el = document.getElementById(selectId);
    if (!el) return;
    el.innerHTML = '<option value="">İlçe seçin</option>';

    if (!cityId) return;

    try {
        const districts = await apiCall(API.locations + '?action=districts&city_id=' + cityId);
        districts.forEach(d => {
            const opt = document.createElement('option');
            opt.value = d.id;
            opt.textContent = d.name;
            el.appendChild(opt);
        });

        if (selectMerkez) {
            const merkez = districts.find(d => d.name === 'Merkez');
            if (merkez) el.value = merkez.id;
        }
    } catch { }
}

// ==========================================
// SPONSOR VENUES (LOBBY)
// ==========================================

async function loadSponsorVenues() {
    try {
        const venues = await apiCall(API.admin + '?action=venues');
        renderSponsorVenues(venues);
    } catch { }
}

function renderSponsorVenues(venues) {
    const section = document.getElementById('sponsorSection');
    const grid = document.getElementById('sponsorGrid');

    if (!venues || venues.length === 0) {
        section.classList.add('hidden');
        return;
    }

    section.classList.remove('hidden');
    grid.innerHTML = venues.map(v => {
        const location = [v.city_name, v.district_name].filter(Boolean).join(' / ');
        const imgSrc = v.image_url
            ? v.image_url
            : 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 120"><rect fill="%231a2035" width="200" height="120"/><text x="100" y="60" text-anchor="middle" fill="%2364748b" font-size="32">🏠</text></svg>');

        return `
            <div class="sponsor-card">
                <div class="sponsor-card-img" style="background-image: url('${imgSrc}')">
                    <span class="sponsor-badge">⭐ SPONSOR</span>
                </div>
                <div class="sponsor-card-body">
                    <h4 class="sponsor-card-name">${escapeHtml(v.name)}</h4>
                    <span class="sponsor-card-location">📍 ${escapeHtml(location)}</span>
                </div>
            </div>
        `;
    }).join('');
}

// ==========================================
// TABLES LIST (LOBBY)
// ==========================================

async function loadTables() {
    const cityId = document.getElementById('filterCity').value;
    const districtId = document.getElementById('filterDistrict').value;
    const gameType = document.getElementById('filterGameType').value;

    let url = API.tables + '?action=list';
    if (cityId) url += '&city_id=' + cityId;
    if (districtId) url += '&district_id=' + districtId;
    if (gameType) url += '&game_type=' + gameType;

    try {
        const tables = await apiCall(url);
        renderTables(tables);
    } catch { }
}

function renderTables(tables) {
    const grid = document.getElementById('tablesGrid');
    const noTables = document.getElementById('noTables');

    if (tables.length === 0) {
        grid.innerHTML = '';
        noTables.classList.remove('hidden');
        return;
    }

    noTables.classList.add('hidden');
    grid.innerHTML = tables.map(t => {
        const gameTypeLabel = t.game_type === '101' ? '🔢 101'
            : t.game_type === 'duz_okey' ? '🎴 Düz Okey'
                : t.game_type === 'hesabina' ? '💰 Hesabına' : '🎮 Normal';

        const badgeClass = t.game_type === 'hesabina' ? 'badge-hesabina'
            : t.game_type === '101' ? 'badge-101' : 'badge-normal';

        const typeBadge = `<span class="card-badge ${badgeClass}">${gameTypeLabel}</span>`;
        const location = [t.city_name, t.district_name].filter(Boolean).join(' / ');
        const currentPlayers = parseInt(t.total_players) || 1;

        let dots = '';
        for (let i = 1; i <= 4; i++) {
            dots += `<div class="player-dot ${i <= currentPlayers ? 'filled' : ''}"></div>`;
        }

        return `
            <div class="table-card" onclick="openTable(${t.id})">
                <div class="card-top">
                    <div class="card-avatar" style="background-image: url('${t.creator_avatar_url}')"></div>
                    <div class="card-info">
                        <h3>${escapeHtml(t.title)}</h3>
                        <span class="card-creator">${escapeHtml(t.creator_name)}</span>
                    </div>
                </div>
                <div class="card-badges">
                    ${typeBadge}
                    <span class="card-badge badge-location">📍 ${escapeHtml(location)}</span>
                    <span class="card-badge badge-seats">👥 ${t.current_count} kişi gelecek</span>
                </div>
                <div class="card-bottom">
                    <div class="player-dots">${dots}</div>
                    <span class="player-count">${currentPlayers}/4 Oyuncu</span>
                </div>
            </div>
        `;
    }).join('');
}

// ==========================================
// TABLE DETAIL
// ==========================================

async function openTable(tableId) {
    currentTableId = tableId;
    lastMessageId = 0;
    showScreen('tableScreen');
    await loadTableDetail();
    startPolling();
}

async function loadTableDetail() {
    if (!currentTableId) return;
    try {
        const t = await apiCall(API.tables + '?action=detail&id=' + currentTableId);
        renderTableDetail(t);
    } catch (err) {
        console.error('Masa detayı yüklenemedi:', err);
    }
}

function renderTableDetail(t) {
    document.getElementById('tableTitle').textContent = t.title;

    const gtEl = document.getElementById('tableGameType');
    if (t.game_type === 'hesabina') {
        gtEl.textContent = '💰 Hesabına';
        gtEl.className = 'meta-badge badge-hesabina';
    } else {
        gtEl.textContent = '🎮 Normal';
        gtEl.className = 'meta-badge badge-normal';
    }

    const location = [t.city_name, t.district_name].filter(Boolean).join(' / ');
    document.getElementById('tableLocation').textContent = '📍 ' + location;

    const statusMap = { waiting: '⏳ Oyuncu Bekleniyor', playing: '🎮 Oyun Başladı', finished: '✅ Tamamlandı' };
    document.getElementById('tableStatus').textContent = statusMap[t.status] || t.status;

    for (let i = 2; i <= 4; i++) {
        document.getElementById('seat' + i).classList.remove('hidden');
    }

    const seat1 = document.getElementById('seat1');
    seat1.querySelector('.seat-avatar').style.backgroundImage = `url('${t.creator_avatar_url}')`;
    seat1.querySelector('.seat-avatar').classList.remove('empty-seat', 'pending-seat');
    seat1.querySelector('.seat-avatar').textContent = '';
    seat1.querySelector('.seat-name').textContent = t.creator_name;

    for (let i = 2; i <= 4; i++) {
        const seatEl = document.getElementById('seat' + i);
        const avatar = seatEl.querySelector('.seat-avatar');
        const nameEl = seatEl.querySelector('.seat-name');
        const seatData = t.seats.find(s => s.seat_number === i && s.status === 'approved');

        if (seatData) {
            avatar.style.backgroundImage = `url('${seatData.avatar_url}')`;
            avatar.classList.remove('empty-seat', 'pending-seat');
            avatar.textContent = '';
            nameEl.textContent = seatData.username;
            avatar.onclick = null;
        } else {
            avatar.style.backgroundImage = '';
            avatar.classList.add('empty-seat');
            avatar.classList.remove('pending-seat');
            avatar.textContent = '+';
            nameEl.textContent = 'Boş Koltuk';

            const pendingSeat = t.seats.find(s => s.seat_number === i && s.status === 'pending');
            if (pendingSeat) {
                avatar.classList.remove('empty-seat');
                avatar.classList.add('pending-seat');
                avatar.style.backgroundImage = `url('${pendingSeat.avatar_url}')`;
                avatar.textContent = '';
                nameEl.textContent = pendingSeat.username + ' (Bekliyor)';
            }

            if (!t.is_creator && t.my_seat_count === 0) {
                avatar.onclick = () => showSeatSelectModal();
            } else {
                avatar.onclick = null;
            }
        }
    }

    const pendingContainer = document.getElementById('pendingRequests');
    const pendingList = document.getElementById('pendingList');
    if (t.is_creator) {
        const pendingSeats = t.seats.filter(s => s.status === 'pending');
        if (pendingSeats.length > 0) {
            pendingContainer.classList.remove('hidden');
            pendingList.innerHTML = pendingSeats.map(s => `
                <div class="pending-item">
                    <div class="pending-avatar" style="background-image: url('${s.avatar_url}')"></div>
                    <div class="pending-info">
                        <div class="pending-name">${escapeHtml(s.username)}</div>
                        <div class="pending-detail">${s.gender === 'erkek' ? '👨' : '👩'} ${s.age} yaş – Koltuk ${s.seat_number}</div>
                    </div>
                    <div class="pending-actions">
                        <button class="btn-approve" onclick="approveSeat(${s.id})">✓ Onayla</button>
                        <button class="btn-reject" onclick="rejectSeat(${s.id})">✕ Reddet</button>
                    </div>
                </div>
            `).join('');
        } else {
            pendingContainer.classList.add('hidden');
        }
    } else {
        pendingContainer.classList.add('hidden');
    }

    const chatPanel = document.getElementById('chatPanel');
    const isMember = t.is_creator || t.seats.some(s => s.user_id == currentUser?.id && s.status === 'approved');
    chatPanel.style.display = isMember ? 'flex' : 'none';

    const creatorControls = document.getElementById('creatorControls');
    if (t.is_creator && t.status === 'waiting') {
        creatorControls.classList.remove('hidden');
        document.getElementById('currentCountDisplay').textContent = t.current_count;
    } else {
        creatorControls.classList.add('hidden');
    }
}

// ==========================================
// CREATOR TABLE MANAGEMENT
// ==========================================

async function adjustCount(delta) {
    const display = document.getElementById('currentCountDisplay');
    const currentVal = parseInt(display.textContent) || 1;
    const newVal = currentVal + delta;
    if (newVal < 1 || newVal > 3) return;
    try {
        await apiPost(API.tables + '?action=update', { table_id: currentTableId, current_count: newVal });
        display.textContent = newVal;
        loadTableDetail();
    } catch (err) { alert(err.message); }
}

async function closeTable() {
    if (!confirm('Masayı kapatmak istediğinize emin misiniz?')) return;
    try {
        await apiPost(API.tables + '?action=close', { table_id: currentTableId });
        goToLobby();
    } catch (err) { alert(err.message); }
}

// ==========================================
// MULTI-SEAT SELECTION
// ==========================================

let availableSeats = [];

function showSeatSelectModal() {
    availableSeats = [];
    for (let i = 1; i <= 4; i++) {
        const seatEl = document.getElementById('seat' + i);
        const avatar = seatEl.querySelector('.seat-avatar');
        if (avatar.classList.contains('empty-seat')) availableSeats.push(i);
    }
    if (availableSeats.length === 0) { alert('Boş koltuk yok!'); return; }

    const container = document.getElementById('seatCheckboxes');
    container.innerHTML = availableSeats.map(num => `
        <label class="seat-checkbox-item">
            <input type="checkbox" value="${num}" class="seat-checkbox" checked>
            <div class="seat-checkbox-card">
                <span class="seat-checkbox-num">Koltuk ${num}</span>
                <span class="seat-checkbox-icon">🪑</span>
            </div>
        </label>
    `).join('');
    const checkboxes = container.querySelectorAll('.seat-checkbox');
    checkboxes.forEach((cb, idx) => cb.checked = idx === 0);
    document.getElementById('seatSelectError').textContent = '';
    document.getElementById('seatSelectModal').classList.remove('hidden');
}

function hideSeatSelectModal() { document.getElementById('seatSelectModal').classList.add('hidden'); }

async function confirmSeatSelection() {
    const checkboxes = document.querySelectorAll('#seatCheckboxes .seat-checkbox:checked');
    const selectedSeats = Array.from(checkboxes).map(cb => parseInt(cb.value));
    if (selectedSeats.length === 0) {
        document.getElementById('seatSelectError').textContent = 'En az bir koltuk seçmelisiniz!';
        return;
    }
    try {
        await apiPost(API.tables + '?action=join', { table_id: currentTableId, seat_numbers: selectedSeats });
        hideSeatSelectModal();
        loadTableDetail();
    } catch (err) { document.getElementById('seatSelectError').textContent = err.message; }
}

async function approveSeat(seatId) {
    try { await apiPost(API.tables + '?action=approve', { seat_id: seatId }); loadTableDetail(); }
    catch (err) { alert(err.message); }
}

async function rejectSeat(seatId) {
    try { await apiPost(API.tables + '?action=reject', { seat_id: seatId }); loadTableDetail(); }
    catch (err) { alert(err.message); }
}

// ==========================================
// CREATE TABLE
// ==========================================

function showCreateModal() {
    document.getElementById('createTableModal').classList.remove('hidden');
    document.getElementById('createError').textContent = '';
}
function hideCreateModal() { document.getElementById('createTableModal').classList.add('hidden'); }

async function handleCreateTable(e) {
    e.preventDefault();
    const errEl = document.getElementById('createError');
    errEl.textContent = '';
    const gameType = document.querySelector('input[name="gameType"]:checked')?.value || 'normal';
    const currentCount = parseInt(document.querySelector('input[name="currentCount"]:checked')?.value) || 1;

    try {
        const data = await apiPost(API.tables + '?action=create', {
            title: document.getElementById('ctTitle').value.trim(),
            game_type: gameType,
            current_count: currentCount,
            city_id: parseInt(document.getElementById('ctCity').value),
            district_id: parseInt(document.getElementById('ctDistrict').value) || null
        });
        hideCreateModal();
        document.getElementById('createTableForm').reset();
        document.getElementById('ctCity').value = '57';
        loadDistricts(57, 'ctDistrict', true);
        openTable(data.table_id);
    } catch (err) { errEl.textContent = err.message; }
}

// ==========================================
// MESSAGING
// ==========================================

async function loadMessages() {
    if (!currentTableId) return;
    try {
        const messages = await apiCall(API.messages + '?action=list&table_id=' + currentTableId + '&after=' + lastMessageId);
        if (messages.length > 0) {
            const container = document.getElementById('chatMessages');
            const welcome = container.querySelector('.chat-welcome');
            if (welcome && lastMessageId === 0) welcome.remove();

            messages.forEach(msg => {
                const isMine = currentUser && msg.username === currentUser.username;
                const time = new Date(msg.created_at).toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' });
                const div = document.createElement('div');
                div.className = 'chat-msg' + (isMine ? ' mine' : '');
                div.innerHTML = `
                    <div class="chat-msg-avatar" style="background-image: url('${msg.avatar_url}')"></div>
                    <div class="chat-msg-body">
                        <div class="chat-msg-name">${escapeHtml(msg.username)}</div>
                        <div class="chat-msg-text">${escapeHtml(msg.message)}</div>
                        <div class="chat-msg-time">${time}</div>
                    </div>`;
                container.appendChild(div);
                lastMessageId = msg.id;
            });
            container.scrollTop = container.scrollHeight;
        }
    } catch { }
}

async function sendMessage() {
    const input = document.getElementById('chatInput');
    const message = input.value.trim();
    if (!message) return;
    try {
        await apiPost(API.messages + '?action=send', { table_id: currentTableId, message });
        input.value = '';
        loadMessages();
    } catch (err) { alert(err.message); }
}

// ==========================================
// POLLING
// ==========================================

function startPolling() {
    stopPolling();
    loadMessages();
    messagePollingInterval = setInterval(loadMessages, 3000);
    tablePollingInterval = setInterval(loadTableDetail, 5000);
}

function stopPolling() {
    if (messagePollingInterval) { clearInterval(messagePollingInterval); messagePollingInterval = null; }
    if (tablePollingInterval) { clearInterval(tablePollingInterval); tablePollingInterval = null; }
}

// ==========================================
// PROFILE MODAL
// ==========================================

function showProfileModal() {
    if (!currentUser) return;
    document.getElementById('profileModal').classList.remove('hidden');
    document.getElementById('profileAvatar').style.backgroundImage = `url('${currentUser.avatar_url}')`;
    document.getElementById('profileUsername').textContent = currentUser.username;
    document.getElementById('profileGender').textContent = currentUser.gender === 'erkek' ? 'Erkek' : 'Kadın';
    document.getElementById('profileAge').textContent = currentUser.age + ' yaş';
    document.getElementById('profileLocation').textContent =
        [currentUser.city_name, currentUser.district_name].filter(Boolean).join(' / ');
}

function hideProfileModal() { document.getElementById('profileModal').classList.add('hidden'); }

async function handleAvatarUpload(e) {
    const file = e.target.files[0];
    if (!file) return;
    const formData = new FormData();
    formData.append('avatar', file);
    try {
        const data = await fetch(API.auth + '?action=upload_avatar', { method: 'POST', body: formData });
        const result = await data.json();
        if (result.error) { alert(result.error); return; }
        currentUser.avatar_url = result.avatar;
        currentUser.avatar = result.avatar.replace('uploads/', '');
        document.getElementById('profileAvatar').style.backgroundImage = `url('${currentUser.avatar_url}')`;
        updateNavbar();
    } catch { alert('Fotoğraf yüklenemedi'); }
}

// ==========================================
// ADMIN SCREEN
// ==========================================

function switchAdminTab(tab) {
    document.querySelectorAll('.admin-tab').forEach(btn => btn.classList.remove('active'));
    document.getElementById('tab' + tab.charAt(0).toUpperCase() + tab.slice(1)).classList.add('active');
    document.getElementById('adminUsersPanel').classList.add('hidden');
    document.getElementById('adminVenuesPanel').classList.add('hidden');

    if (tab === 'users') {
        document.getElementById('adminUsersPanel').classList.remove('hidden');
        loadAdminUsers();
    } else if (tab === 'venues') {
        document.getElementById('adminVenuesPanel').classList.remove('hidden');
        loadAdminVenues();
    }
}

async function loadAdminUsers() {
    const grid = document.getElementById('adminUsersGrid');
    const statsEl = document.getElementById('adminUserStats');
    grid.innerHTML = '<div class="admin-loading">⏳ Yükleniyor...</div>';

    try {
        allAdminUsers = await apiCall(API.admin + '?action=users');
        const total = allAdminUsers.length;
        const admins = allAdminUsers.filter(u => u.is_admin).length;
        const males = allAdminUsers.filter(u => u.gender === 'erkek').length;
        const females = allAdminUsers.filter(u => u.gender === 'kadin').length;

        statsEl.innerHTML = `
            <div class="stat-card"><span class="stat-icon">👥</span><span class="stat-value">${total}</span><span class="stat-label">Toplam Üye</span></div>
            <div class="stat-card"><span class="stat-icon">👨</span><span class="stat-value">${males}</span><span class="stat-label">Erkek</span></div>
            <div class="stat-card"><span class="stat-icon">👩</span><span class="stat-value">${females}</span><span class="stat-label">Kadın</span></div>
            <div class="stat-card"><span class="stat-icon">🛡️</span><span class="stat-value">${admins}</span><span class="stat-label">Admin</span></div>
        `;
        renderAdminUsers(allAdminUsers);
    } catch (err) { grid.innerHTML = `<div class="admin-error">❌ ${err.message}</div>`; }
}

function filterAdminUsers() {
    const q = document.getElementById('adminUserSearch').value.toLowerCase();
    const filtered = allAdminUsers.filter(u =>
        u.username.toLowerCase().includes(q) ||
        (u.city_name || '').toLowerCase().includes(q) ||
        (u.district_name || '').toLowerCase().includes(q)
    );
    renderAdminUsers(filtered);
}

function renderAdminUsers(users) {
    const grid = document.getElementById('adminUsersGrid');
    if (users.length === 0) { grid.innerHTML = '<div class="admin-empty">Kullanıcı bulunamadı</div>'; return; }

    grid.innerHTML = users.map(u => {
        const location = [u.city_name, u.district_name].filter(Boolean).join(' / ') || 'Belirtilmemiş';
        const genderIcon = u.gender === 'erkek' ? '👨' : '👩';
        const genderLabel = u.gender === 'erkek' ? 'Erkek' : 'Kadın';
        const isAdmin = u.is_admin ? '<span class="user-admin-badge">🛡️ Admin</span>' : '';
        const canDelete = !u.is_admin;
        return `
            <div class="admin-user-card ${u.is_admin ? 'is-admin' : ''}">
                <div class="admin-user-avatar">${genderIcon}</div>
                <div class="admin-user-info">
                    <div class="admin-user-top">
                        <span class="admin-user-name">${escapeHtml(u.username)}</span>
                        ${isAdmin}
                    </div>
                    <div class="admin-user-details">
                        <span class="admin-user-detail">🎂 ${u.age} yaş</span>
                        <span class="admin-user-detail">${genderIcon} ${genderLabel}</span>
                        <span class="admin-user-detail">📍 ${escapeHtml(location)}</span>
                        <span class="admin-user-detail">🕐 ${u.created_at_formatted}</span>
                    </div>
                </div>
                <div class="admin-user-actions">
                    ${canDelete ? `<button class="btn-delete-user" onclick="deleteAdminUser(${u.id}, '${escapeHtml(u.username)}')">🗑️</button>` : ''}
                </div>
            </div>`;
    }).join('');
}

async function deleteAdminUser(userId, username) {
    if (!confirm(`"${username}" kullanıcısını silmek istediğinize emin misiniz?`)) return;
    try { await apiPost(API.admin + '?action=delete_user', { user_id: userId }); loadAdminUsers(); }
    catch (err) { alert(err.message); }
}

// ==========================================
// ADMIN - VENUES (with image upload)
// ==========================================

async function loadAdminVenues() {
    const list = document.getElementById('adminVenueList');
    list.innerHTML = '<div class="admin-loading">Yükleniyor...</div>';

    try {
        const venues = await apiCall(API.admin + '?action=venues');
        if (venues.length === 0) {
            list.innerHTML = '<div class="admin-empty">Henüz sponsor mekan yok</div>';
            return;
        }
        list.innerHTML = `
            <h3 style="margin: 1.5rem 0 1rem; color: var(--text-primary)">📋 Mevcut Mekanlar (${venues.length})</h3>
            ${venues.map(v => {
            const hasImage = v.image_url;
            return `
                <div class="venue-item glass-card">
                    ${hasImage ? `<div class="venue-item-img" style="background-image: url('${v.image_url}')"></div>` : ''}
                    <div class="venue-info">
                        <span class="venue-name">🏠 ${escapeHtml(v.name)}</span>
                        <span class="venue-location">📍 ${escapeHtml(v.city_name)}${v.district_name ? ' / ' + escapeHtml(v.district_name) : ''}</span>
                    </div>
                    <button class="btn-delete-venue" onclick="deleteVenue(${v.id})">🗑️</button>
                </div>`;
        }).join('')}`;
    } catch (err) { list.innerHTML = `<div class="admin-error">❌ ${err.message}</div>`; }
}

function handleVenueImagePreview(e) {
    const file = e.target.files[0];
    const preview = document.getElementById('venueImagePreview');
    const placeholder = document.getElementById('uploadPlaceholder');

    if (file) {
        const reader = new FileReader();
        reader.onload = (ev) => {
            preview.src = ev.target.result;
            preview.classList.remove('hidden');
            placeholder.classList.add('hidden');
        };
        reader.readAsDataURL(file);
    } else {
        preview.classList.add('hidden');
        placeholder.classList.remove('hidden');
    }
}

async function handleAddVenue(e) {
    e.preventDefault();
    const errEl = document.getElementById('adminVenueError');
    errEl.textContent = '';

    const formData = new FormData();
    formData.append('name', document.getElementById('avName').value.trim());
    formData.append('city_id', document.getElementById('avCity').value);
    formData.append('district_id', document.getElementById('avDistrict').value || '');

    const imageFile = document.getElementById('venueImageInput').files[0];
    if (imageFile) {
        formData.append('image', imageFile);
    }

    try {
        const res = await fetch(API.admin + '?action=add_venue', { method: 'POST', body: formData });
        const data = await res.json();
        if (!res.ok) throw new Error(data.error || 'Bir hata oluştu');

        // Reset form
        document.getElementById('adminVenueForm').reset();
        document.getElementById('venueImagePreview').classList.add('hidden');
        document.getElementById('uploadPlaceholder').classList.remove('hidden');
        loadAdminVenues();
    } catch (err) { errEl.textContent = err.message; }
}

async function deleteVenue(venueId) {
    if (!confirm('Bu mekanı silmek istediğinize emin misiniz?')) return;
    try { await apiPost(API.admin + '?action=delete_venue', { venue_id: venueId }); loadAdminVenues(); }
    catch (err) { alert(err.message); }
}

// ==========================================
// UTILITY
// ==========================================

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}
