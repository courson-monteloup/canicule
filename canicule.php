<?php
require_once __DIR__ . '/../portail/api/lib/auth.php';
bootSession();
requireLoginPage();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Canicule — Courson-Monteloup</title>
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous"/>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
           background: #f4f5f7; color: #222; font-size: 14px; line-height: 1.5; }

    /* Modales (réutilisées par la modale "nouvelle crise") */
    .auth-card { background:#fff; border-radius:12px; padding:32px; width:340px;
                 box-shadow:0 4px 24px rgba(0,0,0,.1); }
    .auth-card h1 { font-size:1.2rem; color:#1a3a5c; margin-bottom:6px; }
    .auth-card p  { color:#666; font-size:.85rem; margin-bottom:20px; }
    .form-group { margin-bottom:14px; }
    .form-group label { display:block; font-size:.8rem; font-weight:600; color:#555; margin-bottom:4px; }
    .form-group select, .form-group input { width:100%; padding:8px 10px; border:1px solid #d1d5db;
      border-radius:6px; font-size:.9rem; }
    .auth-error { color:#dc2626; font-size:.82rem; margin-top:8px; display:none; }
    .btn-primary { width:100%; padding:10px; background:#1a3a5c; color:#fff; border:none;
                   border-radius:6px; font-size:.9rem; font-weight:600; cursor:pointer; margin-top:6px; }
    .btn-primary:hover { background:#15304e; }

    /* App */
    #app-screen { display:none; flex-direction:column; height:100vh; }

    header { background:#1a3a5c; color:#fff; padding:10px 20px;
             display:flex; align-items:center; gap:12px; flex-shrink:0; }
    .logo-circle { width:38px; height:38px; border-radius:50%; background:#fff; display:flex;
      align-items:center; justify-content:center; flex-shrink:0; overflow:hidden; transition:transform .15s; }
    .logo-circle img { width:100%; height:100%; object-fit:cover; }
    a.logo-link { display:flex; }
    a.logo-link:hover .logo-circle { transform:scale(1.08); }
    .header-title h1 { font-size:1rem; font-weight:700; }
    .header-title p  { font-size:.75rem; opacity:.7; }
    .header-presence { margin-left:auto; font-size:.78rem; opacity:.8; }
    .presence-dot { display:inline-block; width:7px; height:7px; border-radius:50%;
                    background:#4ade80; margin-right:4px; }

    /* Sélecteur de crise */
    .episode-selector { display:flex; align-items:center; gap:8px; margin-left:16px; }
    .episode-selector select { padding:4px 8px; border-radius:6px; border:none; font-size:.8rem; }
    #episode-new-btn { padding:4px 10px; border-radius:6px; border:none; background:#2563eb; color:#fff;
      font-size:.78rem; cursor:pointer; }
    #episode-new-btn:hover { background:#1d4ed8; }
    #episode-rename-btn { background:transparent; border:none; color:#fff; cursor:pointer;
      font-size:.9rem; padding:2px 4px; opacity:.85; }
    #episode-rename-btn:hover { opacity:1; }
    #episode-readonly-badge { background:#f59e0b; color:#1a1a1a; padding:3px 10px; border-radius:12px;
      font-size:.75rem; font-weight:600; }
    #episode-modal { display:none; position:fixed; inset:0; background:rgba(0,0,0,.4);
      align-items:center; justify-content:center; z-index:1000; }

    /* Filtres */
    .filters { padding:8px 16px; background:#fff; border-bottom:1px solid #e5e7eb;
               display:flex; gap:8px; flex-wrap:wrap; align-items:center; flex-shrink:0; }
    .filter-btn { padding:4px 12px; border-radius:16px; border:1px solid #d1d5db;
                  background:#fff; font-size:.78rem; cursor:pointer; transition:all .15s; }
    .filter-btn.active { background:#1a3a5c; color:#fff; border-color:#1a3a5c; }
    .search-input { padding:5px 10px; border:1px solid #d1d5db; border-radius:16px;
                    font-size:.8rem; min-width:220px; }
    .search-input:focus { outline:2px solid #2563eb; border-color:#2563eb; }
    .filters-right { margin-left:auto; font-size:.78rem; color:#888; }

    /* Layout */
    .main-layout { display:flex; flex:1; overflow:hidden; }
    .table-pane { flex:0 0 60%; overflow-y:auto; padding:12px 16px; }
    @media (max-width:900px) {
      .main-layout { flex-direction:column; }
      .table-pane { flex:none; max-height:50vh; }
      #map { height:40vh!important; }
    }

    /* Tableau */
    .table-wrap { overflow-x:auto; }
    table { width:100%; border-collapse:collapse; font-size:.82rem; }
    thead th { background:#f8f9fa; position:sticky; top:0; z-index:1; padding:6px 8px;
               text-align:left; border-bottom:2px solid #e5e7eb; cursor:pointer;
               user-select:none; white-space:nowrap; }
    thead th:hover { background:#eef0f3; }
    thead th .sort-arrow { font-size:.7rem; color:#aaa; margin-left:3px; }
    tbody tr { border-bottom:1px solid #f0f0f0; transition:background .1s; }
    tbody tr:hover { background:#fafbfc; }
    tbody tr.urgent { background:#fff1f1; }
    tbody tr.urgent:hover { background:#fee2e2; }
    tbody tr.visited { opacity:.6; }
    td { padding:5px 8px; vertical-align:middle; }
    td.adresse { font-weight:600; min-width:160px; }
    td.personnes-cell { max-width:180px; }
    .personnes-preview { cursor:pointer; color:#1a3a5c; text-decoration:underline dotted; }
    .personnes-detail { display:none; margin-top:4px; font-size:.78rem; color:#555; }
    .personnes-detail.open { display:block; }
    td select, td input[type=text], td input[type=date] { border:1px solid #e5e7eb; border-radius:4px;
      padding:3px 5px; font-size:.8rem; background:#fff; width:100%; }
    td select:focus, td input:focus { outline:2px solid #2563eb; border-color:#2563eb; }
    .age-badge { display:inline-block; padding:1px 7px; border-radius:10px; font-size:.75rem; font-weight:700; }
    .age-70 { background:#dcfce7; color:#166534; }
    .age-80 { background:#ffedd5; color:#9a3412; }
    .age-90 { background:#fee2e2; color:#991b1b; }
    .situation-urgente { color:#dc2626; font-weight:700; }
    .no-data { text-align:center; padding:32px; color:#999; }
    select:disabled, input:disabled { background:#f3f4f6; color:#888; cursor:not-allowed; }

    /* Carte */
    #map { flex:1; min-height:300px; }

    @keyframes pulse {
      0%,100% { box-shadow:0 0 0 0 rgba(220,38,38,.5); }
      50%      { box-shadow:0 0 0 8px rgba(220,38,38,0); }
    }
  </style>
</head>
<body>

  <!-- Application principale (display:none par défaut) -->
  <div id="app-screen">
    <header>
      <a class="logo-link" href="/apps/index.html" title="Retour à l'accueil du portail">
        <div class="logo-circle">
          <img src="logo_courson_transpa_small400x400.png" alt="Courson" />
        </div>
      </a>
      <div class="header-title">
        <h1>Plan Canicule 2026 — Courson-Monteloup</h1>
        <p id="stats-line">Chargement…</p>
      </div>
      <div class="episode-selector">
        <select id="episode-select"></select>
        <button id="episode-rename-btn" title="Renommer la crise sélectionnée">✎</button>
        <button id="episode-new-btn" title="Créer une nouvelle crise">+ Nouvelle crise</button>
        <span id="episode-readonly-badge" style="display:none">Lecture seule (crise clôturée)</span>
      </div>
      <div class="header-presence" id="presence-bar"></div>
    </header>

    <div id="episode-modal">
      <div class="auth-card" style="width:360px;">
        <h1>Nouvelle crise canicule</h1>
        <p>La crise en cours sera automatiquement clôturée (lecture seule).</p>
        <div class="form-group">
          <label for="episode-nom">Nom de la crise</label>
          <input type="text" id="episode-nom" placeholder="Ex : Vague juillet 2026" maxlength="100"/>
        </div>
        <div class="form-group">
          <label for="episode-date-debut">Date de début</label>
          <input type="date" id="episode-date-debut"/>
        </div>
        <div class="form-group">
          <label for="episode-date-fin">Date de fin (optionnelle)</label>
          <input type="date" id="episode-date-fin"/>
        </div>
        <div class="auth-error" id="episode-error"></div>
        <button class="btn-primary" id="episode-create-submit">Créer et clôturer l'ancienne crise</button>
        <button class="btn-primary" id="episode-cancel" style="background:#999; margin-top:6px;">Annuler</button>
      </div>
    </div>
    <div class="filters">
      <button class="filter-btn active" data-filter="all">Tous</button>
      <button class="filter-btn" data-filter="unassigned">Non assignés</button>
      <button class="filter-btn" data-filter="mine">Assignés à moi</button>
      <button class="filter-btn" data-filter="urgent">Aide nécessaire</button>
      <button class="filter-btn" data-filter="unvisited">Non contactés</button>
      <input type="search" id="search-input" placeholder="Rechercher (nom, prénom, adresse…)" class="search-input"/>
      <span class="filters-right" id="count-label"></span>
    </div>
    <div class="main-layout">
      <div class="table-pane">
        <div class="table-wrap">
          <table id="main-table">
            <thead><tr>
              <th data-col="adresse">Adresse <span class="sort-arrow"></span></th>
              <th data-col="personnes">Personnes</th>
              <th data-col="age_max">Âge max <span class="sort-arrow"></span></th>
              <th data-col="elu_assigne">Élu assigné <span class="sort-arrow"></span></th>
              <th data-col="dernier_contact">Dernier contact <span class="sort-arrow"></span></th>
              <th data-col="dernier_type">Type</th>
              <th data-col="situation">Situation <span class="sort-arrow"></span></th>
              <th data-col="note">Note</th>
            </tr></thead>
            <tbody id="table-body"></tbody>
          </table>
          <div class="no-data" id="no-data" style="display:none">Aucun foyer trouvé.</div>
        </div>
      </div>
      <div id="map"></div>
    </div>
  </div>

  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH" crossorigin="anonymous"></script>
  <script>
    // ── Objet global App ──
    const App = {
      state: null, currentElu: null, elus: [],
      filter: 'all', search: '', sortCol: 'age_max', sortDir: -1,
      map: null, markers: {}, pollTimer: null, heartbeatTimer: null,
      episodes: [], currentEpisodeId: null, readOnly: false, csrfToken: '',
    };

    function h(str) {
      return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    // ── Auth : identité fournie exclusivement par la session du portail ──
    // Plus de sélecteur ni de mot de passe ici : si la session /apps/ n'est pas
    // valide, l'API canicule.php répond 401 sur toute action et on redirige
    // vers le hub, qui gère seul la connexion.

    function redirectToLogin() {
      location.href = '/apps/index.html?retour=' + encodeURIComponent(location.pathname);
    }

    function fetchState() {
      return fetch(`api/canicule.php?action=state${episodeParam()}`, {credentials: 'include'});
    }

    async function boot() {
      await refresh();
      if (!App.state) return; // redirigé vers le hub par refresh(), rien de plus à faire
      document.getElementById('app-screen').style.display = 'flex';
      initMap();
      render();
      App.heartbeatTimer = setInterval(heartbeat, 30000);
      App.pollTimer      = setInterval(poll, 30000);
    }

    boot();

    function episodeParam() {
      return App.currentEpisodeId ? `&episode_id=${encodeURIComponent(App.currentEpisodeId)}` : '';
    }

    function applyEpisodeState(data) {
      App.currentElu       = data.elu;
      App.elus             = data.elus || [];
      App.episodes         = data.episodes || [];
      App.currentEpisodeId = data.episode_id;
      App.readOnly         = data.episode_statut !== 'actif';
      populateEpisodeSelect();
      updateReadOnlyBadge();
    }

    function populateEpisodeSelect() {
      const sel = document.getElementById('episode-select');
      sel.innerHTML = App.episodes.map(ep =>
        `<option value="${ep.id}" ${ep.id === App.currentEpisodeId ? 'selected' : ''}>${h(ep.nom)}${ep.statut === 'clos' ? ' (clôturée)' : ' (active)'}</option>`
      ).join('');
    }

    function updateReadOnlyBadge() {
      document.getElementById('episode-readonly-badge').style.display = App.readOnly ? 'inline-block' : 'none';
    }

    async function refresh() {
      const r = await fetchState();
      if (r.status === 401) { redirectToLogin(); return; }
      App.state = await r.json();
      App.csrfToken = App.state.csrf_token || '';
      applyEpisodeState(App.state);
      render();
    }

    async function heartbeat() {
      const r = await fetch('api/canicule.php?action=heartbeat', {method: 'POST', credentials: 'include', headers: {'X-CSRF-Token': App.csrfToken}});
      if (r.status === 401) { redirectToLogin(); return; }
      if (!r.ok) return;
      const data = await r.json();
      updatePresenceBar(data.presence);
    }

    async function poll() {
      const r = await fetchState();
      if (r.status === 401) { redirectToLogin(); return; }
      if (!r.ok) return;
      const data = await r.json();
      App.csrfToken = data.csrf_token || ''; // la session peut avoir changé (reconnexion dans un autre onglet)
      if (data.version !== App.state?.version) { App.state = data; applyEpisodeState(data); render(); }
      updatePresenceBar(data.presence);
    }

    function updatePresenceBar(presence) {
      const others = (presence || []).filter(e => e !== App.currentElu);
      const bar = document.getElementById('presence-bar');
      if (!presence || presence.length === 0) { bar.innerHTML = ''; return; }
      bar.innerHTML = `<span class="presence-dot"></span>Connectés : ${[App.currentElu, ...others].map(h).join(', ')}`;
    }

    // ── Tableau ──

    function ageBadgeClass(age) {
      if (age >= 90) return 'age-90';
      if (age >= 80) return 'age-80';
      return 'age-70';
    }

    function normalize(s) {
      return String(s ?? '').toLowerCase()
        .normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    }

    function foyerMatchesSearch(foyer, q) {
      if (!q) return true;
      if (normalize(foyer.adresse).includes(q)) return true;
      return foyer.personnes.some(p =>
        normalize(p.nom).includes(q) || normalize(p.prenom).includes(q)
      );
    }

    function filteredFoyers() {
      if (!App.state) return [];
      let foyers = App.state.foyers;
      if (App.filter === 'unassigned') foyers = foyers.filter(f => !f.elu_assigne);
      else if (App.filter === 'mine')      foyers = foyers.filter(f => f.elu_assigne === App.currentElu);
      else if (App.filter === 'urgent')    foyers = foyers.filter(f => f.situation === 'Aide nécessaire');
      else if (App.filter === 'unvisited') foyers = foyers.filter(f => !f.dernier_contact);
      const q = normalize(App.search.trim());
      if (q) foyers = foyers.filter(f => foyerMatchesSearch(f, q));
      return sortFoyers(foyers);
    }

    function sortFoyers(foyers) {
      return [...foyers].sort((a, b) => {
        if (a.situation === 'Aide nécessaire' && b.situation !== 'Aide nécessaire') return -1;
        if (b.situation === 'Aide nécessaire' && a.situation !== 'Aide nécessaire') return 1;
        let va = a[App.sortCol] ?? '', vb = b[App.sortCol] ?? '';
        if (typeof va === 'number' && typeof vb === 'number') return App.sortDir * (vb - va);
        return App.sortDir * String(vb).localeCompare(String(va), 'fr');
      });
    }

    function eluOptions(selected, disabled) {
      return `<select class="elu-sel" data-field="elu_assigne" ${disabled ? 'disabled' : ''}>${
        ['', ...App.elus].map(e =>
          `<option value="${e}" ${e === selected ? 'selected' : ''}>${e || '— Non assigné'}</option>`
        ).join('')
      }</select>`;
    }

    function typeOptions(selected) {
      return ['', 'visite', 'appel'].map(t =>
        `<option value="${t}" ${t === selected ? 'selected' : ''}>${t === 'visite' ? 'Visite' : t === 'appel' ? 'Appel' : '—'}</option>`
      ).join('');
    }

    function situationOptions(selected) {
      return ['', 'Absent', 'RAS', 'À surveiller', 'Aide nécessaire'].map(s =>
        `<option value="${s}" ${s === selected ? 'selected' : ''}>${s || '—'}</option>`
      ).join('');
    }

    function render() {
      const foyers = filteredFoyers();
      const tbody  = document.getElementById('table-body');
      const noData = document.getElementById('no-data');

      document.getElementById('stats-line').textContent =
        `${App.state.foyers.length} foyers · ${App.state.foyers.reduce((n, f) => n + f.personnes.length, 0)} personnes`;
      document.getElementById('count-label').textContent = `${foyers.length} foyer(s) affichés`;

      if (foyers.length === 0) { tbody.innerHTML = ''; noData.style.display = 'block'; updateMapMarkers(foyers); return; }
      noData.style.display = 'none';

      const ro = App.readOnly;

      tbody.innerHTML = foyers.map(foyer => {
        const isUrgent  = foyer.situation === 'Aide nécessaire';
        const isVisited = !!foyer.dernier_contact;
        const rowClass  = isUrgent ? 'urgent' : (isVisited ? 'visited' : '');
        const ageClass  = ageBadgeClass(foyer.age_max);
        const firstP    = foyer.personnes[0];
        const preview   = `${h(firstP.prenom)} ${h(firstP.nom)}${foyer.personnes.length > 1 ? ` +${foyer.personnes.length - 1}` : ''}`;
        const persHtml  = foyer.personnes.map(p =>
          `${h(p.prenom)} ${h(p.nom)} (${h(p.age)} ans)${p.handicap ? ' ♿' : ''}`
        ).join('<br>');
        const disAttr   = ro ? 'disabled' : '';

        return `<tr class="${rowClass}" data-foyer-id="${foyer.id}">
          <td class="adresse">${h(foyer.adresse)}</td>
          <td class="personnes-cell">
            <span class="personnes-preview">${preview}</span>
            <div class="personnes-detail">${persHtml}</div>
          </td>
          <td><span class="age-badge ${ageClass}">${h(foyer.age_max)} ans</span></td>
          <td>${eluOptions(foyer.elu_assigne, ro)}</td>
          <td><input type="date" data-field="date" value="${h(foyer.dernier_contact || '')}" ${disAttr}/></td>
          <td><select data-field="type" ${disAttr}>${typeOptions(foyer.dernier_type)}</select></td>
          <td class="${isUrgent ? 'situation-urgente' : ''}">
            <select data-field="situation" ${disAttr}>${situationOptions(foyer.situation)}</select>
          </td>
          <td><input type="text" data-field="note" value="${h(foyer.note || '')}" placeholder="Note…" ${disAttr}/></td>
        </tr>`;
      }).join('');

      updateMapMarkers(foyers);
      updatePresenceBar(App.state.presence);
    }

    // Debounce note
    const saveDebounce = {};

    document.getElementById('table-body').addEventListener('change', async (e) => {
      const row = e.target.closest('tr[data-foyer-id]');
      if (!row) return;
      const foyer_id = row.dataset.foyerId;
      const field    = e.target.dataset.field;
      if (field === 'elu_assigne') {
        const r = await fetch(`api/canicule.php?action=assign&foyer_id=${foyer_id}${episodeParam()}`, {
          method: 'PATCH', credentials: 'include',
          headers: {'Content-Type': 'application/json', 'X-CSRF-Token': App.csrfToken},
          body: JSON.stringify({elu: e.target.value}),
        });
        if (r.status === 409) alert('Cette crise est clôturée : modification refusée.');
        await refresh();
      }
      if (['type', 'situation'].includes(field)) {
        await saveContact(foyer_id, row);
      }
    });

    document.getElementById('table-body').addEventListener('input', (e) => {
      const row = e.target.closest('tr[data-foyer-id]');
      if (!row) return;
      const foyer_id = row.dataset.foyerId;
      if (e.target.dataset.field === 'note') {
        clearTimeout(saveDebounce[foyer_id]);
        saveDebounce[foyer_id] = setTimeout(() => saveContact(foyer_id, row), 1000);
      }
    });

    document.getElementById('table-body').addEventListener('click', (e) => {
      if (e.target.classList.contains('personnes-preview')) {
        e.target.nextElementSibling.classList.toggle('open');
      }
    });

    async function saveContact(foyer_id, row) {
      const foyer      = App.state.foyers.find(f => f.id === foyer_id);
      const type       = row.querySelector('[data-field=type]')?.value || '';
      const situation  = row.querySelector('[data-field=situation]')?.value || '';
      const note       = row.querySelector('[data-field=note]')?.value || '';
      const date       = row.querySelector('[data-field=date]')?.value || new Date().toISOString().slice(0, 10);
      const personnes_ids = foyer ? foyer.personnes.map(p => p.id) : [];
      if (!type && !situation && !note) return;
      const r = await fetch(`api/canicule.php?action=contact&foyer_id=${foyer_id}${episodeParam()}`, {
        method: 'POST', credentials: 'include',
        headers: {'Content-Type': 'application/json', 'X-CSRF-Token': App.csrfToken},
        body: JSON.stringify({elu: App.currentElu, type, situation, note, date, personnes_ids}),
      });
      if (r.status === 409) alert('Cette crise est clôturée : modification refusée.');
      await refresh();
    }

    // ── Crises ──

    document.getElementById('episode-select').addEventListener('change', async (e) => {
      App.currentEpisodeId = e.target.value;
      await refresh();
    });

    document.getElementById('episode-rename-btn').addEventListener('click', async () => {
      const current = App.episodes.find(ep => ep.id === App.currentEpisodeId);
      if (!current) return;
      const nom = prompt('Nouveau nom de la crise :', current.nom);
      if (nom === null) return;
      const trimmed = nom.trim();
      if (!trimmed) { alert('Le nom ne peut pas être vide.'); return; }

      const r = await fetch(`api/canicule.php?action=episode_rename&episode_id=${encodeURIComponent(current.id)}`, {
        method: 'PATCH', credentials: 'include',
        headers: {'Content-Type': 'application/json', 'X-CSRF-Token': App.csrfToken},
        body: JSON.stringify({nom: trimmed}),
      });
      if (!r.ok) { alert('Erreur lors du renommage.'); return; }
      await refresh();
    });

    document.getElementById('episode-new-btn').addEventListener('click', () => {
      document.getElementById('episode-nom').value = '';
      document.getElementById('episode-date-debut').value = new Date().toISOString().slice(0, 10);
      document.getElementById('episode-date-fin').value = '';
      document.getElementById('episode-error').style.display = 'none';
      document.getElementById('episode-modal').style.display = 'flex';
    });

    document.getElementById('episode-cancel').addEventListener('click', () => {
      document.getElementById('episode-modal').style.display = 'none';
    });

    document.getElementById('episode-create-submit').addEventListener('click', async () => {
      const nom = document.getElementById('episode-nom').value.trim();
      const dateDebut = document.getElementById('episode-date-debut').value;
      const dateFin = document.getElementById('episode-date-fin').value || null;
      const err = document.getElementById('episode-error');
      if (!nom) { err.textContent = 'Le nom de la crise est requis.'; err.style.display = 'block'; return; }

      const r = await fetch('api/canicule.php?action=episode_create', {
        method: 'POST', credentials: 'include',
        headers: {'Content-Type': 'application/json', 'X-CSRF-Token': App.csrfToken},
        body: JSON.stringify({nom, date_debut: dateDebut, date_fin: dateFin}),
      });
      if (!r.ok) { err.textContent = 'Erreur lors de la création.'; err.style.display = 'block'; return; }
      const data = await r.json();
      document.getElementById('episode-modal').style.display = 'none';
      App.currentEpisodeId = data.episode.id;
      await refresh();
    });

    // Filtres
    document.querySelectorAll('.filter-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        App.filter = btn.dataset.filter;
        render();
      });
    });

    // Recherche
    document.getElementById('search-input').addEventListener('input', (e) => {
      App.search = e.target.value;
      render();
    });

    // Tri colonnes
    document.querySelectorAll('thead th[data-col]').forEach(th => {
      th.addEventListener('click', () => {
        const col = th.dataset.col;
        if (App.sortCol === col) App.sortDir *= -1;
        else { App.sortCol = col; App.sortDir = -1; }
        document.querySelectorAll('.sort-arrow').forEach(a => a.textContent = '');
        th.querySelector('.sort-arrow')?.textContent !== undefined &&
          (th.querySelector('.sort-arrow').textContent = App.sortDir === -1 ? ' ▼' : ' ▲');
        render();
      });
    });

    // ── Carte ──

    function markerColor(foyer) {
      if (foyer.situation === 'Aide nécessaire') return '#dc2626';
      if (foyer.age_max >= 90) return '#dc2626';
      if (foyer.age_max >= 80) return '#f97316';
      return '#22c55e';
    }

    function createMarkerIcon(foyer) {
      const color   = markerColor(foyer);
      const visited = !!foyer.dernier_contact;
      const urgent  = foyer.situation === 'Aide nécessaire';
      const opacity = (visited && !urgent) ? 0.45 : 1;
      const pulse   = !visited || urgent;
      const anim    = pulse ? 'animation:pulse 1.5s infinite;' : '';
      const html = `<div style="width:16px;height:16px;border-radius:50%;background:${color};border:2px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.4);opacity:${opacity};${anim}"></div>`;
      return L.divIcon({html, className: '', iconSize: [16, 16], iconAnchor: [8, 8]});
    }

    function initMap() {
      // Centre approximatif du village ; sera recadré sur les marqueurs au premier render
      App.map = L.map('map').setView([48.593, 2.146], 15);
      App.mapAutoFitted = false;
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© OpenStreetMap contributors',
        maxZoom: 19,
      }).addTo(App.map);
    }

    function updateMapMarkers(foyers) {
      if (!App.map) return;
      const ids = new Set(foyers.map(f => f.id));
      Object.keys(App.markers).forEach(id => {
        if (!ids.has(id)) { App.map.removeLayer(App.markers[id]); delete App.markers[id]; }
      });
      foyers.forEach(foyer => {
        if (!foyer.coords) return;
        const [lat, lon] = foyer.coords;
        const popup = `<strong>${h(foyer.adresse)}</strong><br>${foyer.personnes.map(p => `${h(p.prenom)} ${h(p.nom)} (${h(p.age)} ans)`).join('<br>')}<br><em>Élu : ${h(foyer.elu_assigne || 'Non assigné')}</em><br>${foyer.dernier_contact ? `Dernier contact : ${h(foyer.dernier_contact)}` : '<strong>Pas encore contacté</strong>'}${foyer.situation ? `<br>Situation : ${h(foyer.situation)}` : ''}`;
        if (App.markers[foyer.id]) {
          App.markers[foyer.id].setIcon(createMarkerIcon(foyer));
          App.markers[foyer.id].getPopup().setContent(popup);
        } else {
          const m = L.marker([lat, lon], {icon: createMarkerIcon(foyer)}).bindPopup(popup).addTo(App.map);
          m.on('click', () => {
            const row = document.querySelector(`tr[data-foyer-id="${foyer.id}"]`);
            if (row) { row.scrollIntoView({behavior: 'smooth', block: 'center'}); row.style.outline = '2px solid #2563eb'; setTimeout(() => row.style.outline = '', 2000); }
          });
          App.markers[foyer.id] = m;
        }
      });

      // Auto-fit la carte sur tous les marqueurs au premier render
      if (!App.mapAutoFitted) {
        const markerObjs = Object.values(App.markers);
        if (markerObjs.length > 0) {
          const group = L.featureGroup(markerObjs);
          App.map.fitBounds(group.getBounds().pad(0.15));
          App.mapAutoFitted = true;
        }
      }
    }
  </script>
</body>
</html>
