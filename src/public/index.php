
<?php
session_start();
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
require __DIR__ . '/../app/config.php';

// Nhận điều kiện lọc
$q = trim($_GET['q'] ?? '');
$type = (int)($_GET['type'] ?? 0);
$province = (int)($_GET['province'] ?? 0);
$commune = (int)($_GET['commune'] ?? 0);
$address = trim($_GET['address'] ?? '');

// Truy vấn di sản đã công bố
$sql = "
    SELECT
        d.*,
        l.TenLoai,
        x.TenXaPhuong,
        t.TenTinh,
        (
            SELECT h.DuongDan
            FROM HINH_ANH_DI_SAN h
            WHERE h.MaDiSan = d.MaDiSan
            ORDER BY h.LaAnhDaiDien DESC, h.ThuTuHienThi
            LIMIT 1
        ) AS Anh
    FROM DI_SAN_VAN_HOA d
    JOIN LOAI_DI_SAN l ON l.MaLoai = d.MaLoai
    LEFT JOIN XA_PHUONG x ON x.MaXaPhuong = d.MaXaPhuong
    LEFT JOIN TINH_THANH t ON t.MaTinh = x.MaTinh
    WHERE d.TrangThaiCho = 'cong_bo'
";

$args = [];

// Lọc từ khóa
if ($q !== '') {
    $sql .= "
        AND (
            d.TenDiSan LIKE ?
            OR d.DiaChi LIKE ?
            OR d.MoTa LIKE ?
        )
    ";
    $keyword = "%$q%";
    array_push($args, $keyword, $keyword, $keyword);
}

// Lọc loại
if ($type > 0) {
    $sql .= " AND d.MaLoai = ?";
    $args[] = $type;
}

// Lọc tỉnh/thành
if ($province > 0) {
    $sql .= " AND x.MaTinh = ?";
    $args[] = $province;
}

// Lọc xã/phường
if ($commune > 0) {
    $sql .= " AND d.MaXaPhuong = ?";
    $args[] = $commune;
}

// Lọc địa chỉ
if ($address !== '') {
    $sql .= " AND d.DiaChi LIKE ?";
    $args[] = "%$address%";
}

$sql .= " ORDER BY d.TenDiSan";

$stmt = $pdo->prepare($sql);
$stmt->execute($args);
$places = $stmt->fetchAll();

// Danh sách tên di sản đã công bố dùng cho gợi ý tìm kiếm tức thì
$searchSuggestions = $pdo->query("
    SELECT MaDiSan, TenDiSan
    FROM DI_SAN_VAN_HOA
    WHERE TrangThaiCho = 'cong_bo'
    ORDER BY TenDiSan
")->fetchAll();


// Lấy loại di sản từ database
$types = $pdo->query("
    SELECT MaLoai, TenLoai
    FROM LOAI_DI_SAN
    ORDER BY TenLoai
")->fetchAll();

// Lấy tỉnh/thành
$provinces = $pdo->query("
    SELECT MaTinh, TenTinh
    FROM TINH_THANH
    ORDER BY TenTinh
")->fetchAll();

// Lấy xã/phường
$communes = $pdo->query("
    SELECT MaXaPhuong, MaTinh, TenXaPhuong
    FROM XA_PHUONG
    ORDER BY TenXaPhuong
")->fetchAll();

// Dữ liệu có tọa độ để hiển thị bản đồ
$mapRows = array_values(array_filter(
    $places,
    fn($p) => $p['ViDo'] !== null && $p['KinhDo'] !== null
));
// Lấy danh sách mã di sản đã yêu thích của người dùng hiện tại
$favoriteIds = [];
if (!empty($_SESSION['user_id'])) {
    try {
        $favStmt = $pdo->prepare("SELECT MaDiSan FROM YEU_THICH_DI_SAN WHERE MaNguoiDung = ?");
        $favStmt->execute([(int)$_SESSION['user_id']]);
        $favoriteIds = array_map('intval', $favStmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (PDOException $e) {
        $favoriteIds = [];
    }
}
$favoriteMap = array_flip($favoriteIds);
function diSanIcon(string $type): string {
    $name = mb_strtolower($type, 'UTF-8');
    if (str_contains($name, 'lễ hội')) return '🎉';
    if (str_contains($name, 'làng nghề')) return '🧺';
    if (str_contains($name, 'bảo tàng')) return '🏛️';
    if (str_contains($name, 'đình') || str_contains($name, 'chùa')) return '🛕';
    if (str_contains($name, 'kiến trúc')) return '🏯';
    if (str_contains($name, 'lịch sử')) return '🏺';
    return '📍';
}

?>

<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Di sản Vĩnh Long | Khám phá bản đồ văn hóa</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="assets/style.css?v=20261130scrollsearch3">
</head>
<body class="explorer-page">
<nav class="explorer-nav">
 <div class="container-fluid px-lg-4 nav-main-row">
  <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
   <span class="brand-mark">DS</span><span><strong>DI SẢN VĨNH LONG</strong><small>Không gian văn hóa số</small></span>
  </a>
  <form method="get" class="nav-search-tools" aria-label="Tìm kiếm và lọc di sản">
   <input id="searchKeyword" name="q" value="<?= e($q) ?>" class="form-control nav-keyword" placeholder="Tìm di sản..." aria-label="Tìm di sản">
   <div id="publicSearchSuggestions" class="heritage-suggestions" role="listbox" aria-label="Gợi ý di sản"></div>
   <select id="filterType" name="type" class="form-select nav-select nav-type" aria-label="Lọc loại hình"><option value="0">Tất cả loại</option><?php foreach ($types as $t): ?><option value="<?= $t['MaLoai'] ?>" <?= $type === (int)$t['MaLoai'] ? 'selected' : '' ?>><?= e($t['TenLoai']) ?></option><?php endforeach; ?></select>
   <select id="filterProvince" name="province" class="form-select nav-select nav-province" aria-label="Lọc tỉnh thành"><option value="0">Tất cả khu vực</option><?php foreach ($provinces as $p): ?><option value="<?= $p['MaTinh'] ?>" <?= $province === (int)$p['MaTinh'] ? 'selected' : '' ?>><?= e($p['TenTinh']) ?></option><?php endforeach; ?></select>
   <select id="filterCommune" name="commune" class="form-select nav-select nav-commune" aria-label="Lọc xã phường"><option value="0">Tất cả xã/phường</option><?php foreach ($communes as $c): ?><option value="<?= $c['MaXaPhuong'] ?>" data-province="<?= $c['MaTinh'] ?>" <?= $commune === (int)$c['MaXaPhuong'] ? 'selected' : '' ?>><?= e($c['TenXaPhuong']) ?></option><?php endforeach; ?></select>
   <input id="filterAddress" name="address" value="<?= e($address) ?>" class="form-control nav-address" placeholder="Địa chỉ" aria-label="Địa chỉ">
   <select id="radiusSelect" class="form-select nav-radius" aria-label="Bán kính"><option value="2000">2 km</option><option value="5000" selected>5 km</option><option value="10000">10 km</option><option value="20000">20 km</option></select>
   <button class="btn btn-primary nav-submit" title="Tìm kiếm" aria-label="Tìm kiếm">⌕</button>
   <button type="button" id="locateMe" class="btn btn-outline-primary nav-icon-btn" title="Vị trí hiện tại" aria-label="Vị trí hiện tại">◎</button>
   <button type="button" id="nearbyButton" class="btn btn-outline-primary nav-nearby" title="Tìm di sản gần đây">Gần đây</button>
   <button type="button" id="resetNearby" class="btn btn-light nav-reset" title="Đặt lại tìm kiếm lân cận">↺</button>
  </form>
  <div class="nav-account-tools">
   <a class="btn btn-outline-primary rounded-pill" href="events.php">Sự kiện</a>
   <?php if (!empty($_SESSION['admin_id'])): ?>
    <span class="small text-secondary d-none d-xl-inline">Quản trị: <strong><?= e($_SESSION['admin_name'] ?? 'Admin') ?></strong></span>
    <a class="btn btn-dark rounded-pill" href="admin.php">Trang quản trị</a>
    <a class="btn btn-outline-secondary rounded-pill" href="admin_logout.php">Đăng xuất</a>
   <?php elseif (!empty($_SESSION['user_id'])): ?>
    <a id="navFavLink" class="btn btn-light nav-fav <?= !empty($favoriteIds) ? 'has-favorites' : '' ?>" href="favorites.php" title="Di sản yêu thích" aria-label="Di sản yêu thích"><?= !empty($favoriteIds) ? '♥' : '♡' ?></a>
    <span class="small text-secondary d-none d-xl-inline">Xin chào, <strong><?= e($_SESSION['user_name'] ?? 'Người dùng') ?></strong></span>
    <a class="btn btn-outline-primary rounded-pill" href="logout.php">Đăng xuất</a>
   <?php else: ?>
    <a class="btn btn-outline-primary rounded-pill" href="login.php">Đăng nhập</a>
    <a class="btn btn-primary rounded-pill" href="register.php">Đăng ký</a>
   <?php endif; ?>
  </div>
 </div>
</nav>



<main class="container-fluid px-lg-4 py-3" id="explore">
 <div class="mb-3">
  <span class="eyebrow">BẢN ĐỒ KHÁM PHÁ</span><h2 class="section-heading mb-0">Tìm di sản quanh bạn</h2>
 </div>
 <div class="heritage-category-filters" id="heritageCategoryFilters" aria-label="Lọc theo loại hình di sản">
  <button type="button" class="heritage-filter-chip <?= $type === 0 ? 'active' : '' ?>" data-type-id="0"><span class="filter-chip-icon">✦</span><span>Tất cả</span></button>
  <?php foreach ($types as $t): ?>
   <button type="button" class="heritage-filter-chip <?= $type === (int)$t['MaLoai'] ? 'active' : '' ?>" data-type-id="<?= (int)$t['MaLoai'] ?>"><span class="filter-chip-icon"><?= diSanIcon($t['TenLoai']) ?></span><span><?= e($t['TenLoai']) ?></span></button>
  <?php endforeach; ?>
 </div>
 <div class="explore-layout">
  <aside class="place-sidebar">
   <div class="sidebar-heading">
    <div><strong>Danh sách di sản</strong><small>Chọn một địa điểm để xem trên bản đồ</small></div>
   </div>
   <div id="placeList" class="place-list">
    <?php foreach ($places as $p): ?>
     <article class="place-item" data-id="<?= (int)$p['MaDiSan'] ?>" data-type-id="<?= (int)$p['MaLoai'] ?>">
      <div class="place-thumb"><?php if ($p['Anh']): ?><img src="<?= e($p['Anh']) ?>" alt="<?= e($p['TenDiSan']) ?>"><?php else: ?><span>DI SẢN</span><?php endif; ?></div>
      <div class="place-item-content">
       <span class="place-type"><span class="place-type-icon"><?= diSanIcon($p['TenLoai']) ?></span><?= e($p['TenLoai']) ?></span>
       <h3><?= e($p['TenDiSan']) ?></h3>
       <p><?= e($p['DiaChi'] ?? 'Chưa cập nhật địa chỉ') ?></p>
       <div class="d-flex gap-2 flex-wrap">
        <button class="btn btn-sm btn-outline-success focus-place" data-id="<?= (int)$p['MaDiSan'] ?>">Xem trên bản đồ</button>
        <a class="btn btn-sm btn-link text-primary p-1" href="detail.php?id=<?= (int)$p['MaDiSan'] ?>">Chi tiết</a>
        <?php if (!empty($_SESSION['user_id'])): ?>
        <?php $isFav = isset($favoriteMap[(int)$p['MaDiSan']]); ?>
        <form method="post" action="favorite_action.php" class="d-inline js-favorite-form" data-id="<?= (int)$p['MaDiSan'] ?>">
         <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
         <input type="hidden" name="id" value="<?= (int)$p['MaDiSan'] ?>">
         <input type="hidden" name="return" value="index.php">
         <button type="submit" class="btn btn-sm btn-fav-toggle py-1 <?= $isFav ? 'is-favorited' : '' ?>" data-fav-btn="<?= (int)$p['MaDiSan'] ?>" data-fav-mode="icon" aria-pressed="<?= $isFav ? 'true' : 'false' ?>" title="<?= $isFav ? 'Bỏ yêu thích' : 'Thêm yêu thích' ?>"><?= $isFav ? '♥' : '♡' ?></button>
        </form>
        <?php endif; ?>
       </div>
      </div>
     </article>
    <?php endforeach; ?>
    <?php if (!$places): ?><div class="empty-state">Chưa có di sản phù hợp với điều kiện tìm kiếm.</div><?php endif; ?>
   </div>
  </aside>
  <section class="map-panel">
   <div class="map-toolbar">
    <div><strong>Bản đồ di sản</strong></div>
    <div class="d-flex gap-2"><button id="resetMap" class="btn btn-sm btn-light" type="button">Xem toàn bộ</button></div>
   </div>
   <div id="map"></div>
   <div class="map-legend"><span><i class="legend-dot"></i> Di sản</span><span><i class="legend-dot user-dot"></i> Vị trí GPS</span><span><i class="legend-dot selected-dot"></i> Địa điểm đang chọn</span></div>
   <div id="mapFeedback" class="map-feedback" aria-live="polite"></div>
  </section>
 </div>
 <section class="intro-strip mt-4">
  <div><span class="eyebrow">SỐ HÓA DI SẢN VĂN HÓA</span><h2>Di sản được lưu giữ bằng dữ liệu và câu chuyện.</h2><p>Thông tin, hình ảnh và tư liệu được tổ chức theo từng hồ sơ, giúp việc tra cứu và khám phá di sản thuận tiện hơn.</p></div>
 </section>
</main>
<footer class="site-footer">Nền tảng số hóa di sản văn hóa tích hợp bản đồ số · Vĩnh Long <span>© 2026</span></footer>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const places = <?= json_encode($mapRows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const map = L.map('map', {scrollWheelZoom: true}).setView([10.25,105.95], 9);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom:19, attribution:'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'}).addTo(map);
const markers = new Map();
let currentPosition = null;
let searchOrigin = null;
let userMarker = null;
let nearbyCircle = null;
const listItems = [...document.querySelectorAll('.place-item')];
const statusEl = document.getElementById('mapFeedback');
function esc(value){return String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
const isLoggedIn = <?= !empty($_SESSION['user_id']) ? 'true' : 'false' ?>;
const csrfToken = <?= json_encode($_SESSION['csrf_token']) ?>;
const favoriteIds = new Set(<?= json_encode(array_values($favoriteIds)) ?>.map(Number));
const searchSuggestions = <?= json_encode($searchSuggestions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

function iconForPlace(place, selected=false){
 const type=String(place.TenLoai||'').toLowerCase();
 const symbol=type.includes('lễ hội')?'🎉':type.includes('làng nghề')?'🧺':type.includes('bảo tàng')?'🏛️':(type.includes('đình')||type.includes('chùa'))?'🛕':type.includes('kiến trúc')?'🏯':type.includes('lịch sử')?'🏺':'📍';
 return L.divIcon({className:'heritage-marker-wrap',html:`<span class="heritage-marker ${selected?'selected':''}">${symbol}</span>`,iconSize:selected?[36,36]:[32,32],iconAnchor:selected?[18,18]:[16,16]});
}
let selectedPlaceId = null;
let routeLayer = null;
let routeStartMarker = null;
let selectedRouteTarget = null;
function setSelectedMarker(id){
 selectedPlaceId=Number(id);
 markers.forEach((marker, markerId)=>{const place=places.find(p=>Number(p.MaDiSan)===markerId);if(place)marker.setIcon(iconForPlace(place,markerId===selectedPlaceId));});
 listItems.forEach(el=>el.classList.toggle('active',Number(el.dataset.id)===selectedPlaceId));
}


function updateFavoriteButtons(heritageId, isFavorited, totalCount) {
 const idNum = Number(heritageId);
 if (isFavorited) {
  favoriteIds.add(idNum);
 } else {
  favoriteIds.delete(idNum);
 }

 document.querySelectorAll(`[data-fav-btn="${idNum}"]`).forEach(btn => {
  btn.classList.toggle('is-favorited', isFavorited);
  btn.setAttribute('aria-pressed', isFavorited ? 'true' : 'false');
  btn.title = isFavorited ? 'Bỏ yêu thích' : 'Thêm yêu thích';
  if (btn.dataset.favMode === 'label') {
   btn.textContent = isFavorited ? '♥ Đã thích' : '♡ Yêu thích';
  } else {
   btn.textContent = isFavorited ? '♥' : '♡';
  }
 });

 const navFavLink = document.getElementById('navFavLink');
 if (navFavLink) {
  const hasAny = typeof totalCount === 'number' ? totalCount > 0 : favoriteIds.size > 0;
  navFavLink.classList.toggle('has-favorites', hasAny);
  navFavLink.textContent = hasAny ? '♥' : '♡';
 }
}

document.addEventListener('submit', async (ev) => {
 const form = ev.target.closest('.js-favorite-form');
 if (!form) return;
 ev.preventDefault();
 ev.stopPropagation();

 const id = Number(form.dataset.id || form.querySelector('input[name="id"]')?.value || 0);
 if (!id) return;

 const btn = form.querySelector('button');
 if (btn?.dataset.loading === '1') return;
 if (btn) btn.dataset.loading = '1';

 const wasFavorited = favoriteIds.has(id);
 // Cập nhật giao diện ngay lập tức để phản hồi mượt mà
 updateFavoriteButtons(id, !wasFavorited);

 try {
  const res = await fetch(form.getAttribute('action') || 'favorite_action.php', {
   method: 'POST',
   headers: {
    'X-Requested-With': 'XMLHttpRequest',
    'Accept': 'application/json'
   },
   body: new FormData(form)
  });

  if (res.status === 401) {
   window.location.href = 'login.php';
   return;
  }

  const data = await res.json();
  if (res.ok && data.success) {
   updateFavoriteButtons(id, Boolean(data.favorited), Number(data.count));
   // Cập nhật lại nội dung popup nếu marker đang mở
   const marker = markers.get(id);
   const place = places.find(item => Number(item.MaDiSan) === id);
   if (marker && place) {
    marker.setPopupContent(popupHtml(place));
   }
  } else {
   updateFavoriteButtons(id, wasFavorited);
   if (data?.message) alert(data.message);
  }
 } catch (err) {
  updateFavoriteButtons(id, wasFavorited);
 } finally {
  if (btn) delete btn.dataset.loading;
 }
});

function popupHtml(p){
 const lat=Number(p.ViDo), lng=Number(p.KinhDo);
 const id=Number(p.MaDiSan);
 const isFav=favoriteIds.has(id);
 return `<div class="heritage-popup">${p.Anh?`<img src="${esc(p.Anh)}" alt="">`:''}<span>${esc(p.TenLoai)}</span><h3>${esc(p.TenDiSan)}</h3><p>${esc(p.DiaChi || 'Chưa cập nhật địa chỉ')}</p><div class="popup-actions"><a class="popup-btn-detail" href="detail.php?id=${id}">Xem chi tiết</a><button type="button" class="popup-route-toggle" data-route-id="${id}" onclick="startRouteTo(${lat},${lng},${JSON.stringify(String(p.TenDiSan)).replace(/"/g,'&quot;')})">↗ Đường đi</button>${isLoggedIn?`<form method="post" action="favorite_action.php" class="js-favorite-form" data-id="${id}"><input type="hidden" name="csrf_token" value="${csrfToken}"><input type="hidden" name="id" value="${id}"><input type="hidden" name="return" value="index.php"><button type="submit" class="btn-fav-toggle ${isFav?'is-favorited':''}" data-fav-btn="${id}" data-fav-mode="label" aria-pressed="${isFav?'true':'false'}">${isFav?'♥ Đã thích':'♡ Yêu thích'}</button></form>`:''}</div></div>`;
}
places.forEach(p=>{
 const lat=Number(p.ViDo), lng=Number(p.KinhDo);
 if(!Number.isFinite(lat)||!Number.isFinite(lng)) return;
 const marker=L.marker([lat,lng],{icon:iconForPlace(p),title:p.TenDiSan}).addTo(map).bindPopup(popupHtml(p),{maxWidth:290});
 marker.on('click',()=>{searchOrigin={lat,lng,label:p.TenDiSan,id:Number(p.MaDiSan)};setSelectedMarker(p.MaDiSan);});
 markers.set(Number(p.MaDiSan),marker);
});

function focusPlace(id){
 const marker=markers.get(Number(id)); if(!marker)return;
 const ll=marker.getLatLng();
 map.flyTo(ll,17,{duration:1.1});
 marker.openPopup();
 setSelectedMarker(id);
 const selected=places.find(p=>Number(p.MaDiSan)===Number(id));
 if(selected){searchOrigin={lat:Number(selected.ViDo),lng:Number(selected.KinhDo),label:selected.TenDiSan,id:Number(id)};selectedRouteTarget={lat:Number(selected.ViDo),lng:Number(selected.KinhDo),label:selected.TenDiSan};}
}
document.querySelectorAll('.focus-place').forEach(btn=>btn.addEventListener('click',()=>focusPlace(btn.dataset.id)));
listItems.forEach(el=>el.addEventListener('click',ev=>{if(!ev.target.closest('a,button'))focusPlace(el.dataset.id);}));
document.getElementById('resetMap').addEventListener('click',()=>{
 listItems.forEach(el=>el.classList.remove('active'));
 selectedPlaceId=null;markers.forEach((marker,id)=>{const place=places.find(p=>Number(p.MaDiSan)===id);if(place)marker.setIcon(iconForPlace(place));});selectedRouteTarget=null;
 resetNearby('Đang hiển thị các di sản thuộc bộ lọc hiện tại.');
});
function clearRoute(showMessage=true){
 if(routeLayer){map.removeLayer(routeLayer);routeLayer=null;}
 if(routeStartMarker){map.removeLayer(routeStartMarker);routeStartMarker=null;}
 selectedRouteTarget=null;
 document.querySelectorAll('.popup-route-toggle').forEach(btn=>btn.textContent='↗ Đường đi');
 if(showMessage) statusEl.textContent='Đã xóa đường đi.';
}
function getCurrentGps(){
 return new Promise((resolve,reject)=>{
  if(!navigator.geolocation){reject(new Error('Thiết bị hoặc trình duyệt chưa hỗ trợ GPS. Vui lòng bật dịch vụ vị trí.'));return;}
  navigator.geolocation.getCurrentPosition(pos=>resolve({lat:pos.coords.latitude,lng:pos.coords.longitude}),err=>reject(new Error(err.code===1?'Bạn chưa cấp quyền GPS. Vui lòng bật/kết nối vị trí và cho phép website truy cập GPS rồi thử lại.':'Chưa lấy được GPS. Vui lòng bật dịch vụ vị trí, kiểm tra kết nối và thử lại trên localhost hoặc HTTPS.')),{enableHighAccuracy:true,timeout:15000,maximumAge:15000});
 });
}
async function startRouteTo(lat,lng,label){
 const targetLat=Number(lat), targetLng=Number(lng), targetLabel=String(label||'Địa điểm đã chọn');
 if(routeLayer && selectedRouteTarget && Math.abs(selectedRouteTarget.lat-targetLat)<0.000001 && Math.abs(selectedRouteTarget.lng-targetLng)<0.000001){
  clearRoute();
  return;
 }
 selectedRouteTarget={lat:targetLat,lng:targetLng,label:targetLabel};
 document.querySelectorAll('.popup-route-toggle').forEach(btn=>btn.textContent='↗ Đường đi');
 const activeButton=document.querySelector(`.popup-route-toggle[data-route-id="${[...places].find(p=>Number(p.ViDo)===targetLat && Number(p.KinhDo)===targetLng)?.MaDiSan || ''}"]`);
 if(activeButton) activeButton.textContent='× Xóa đường đi';
 statusEl.textContent='Đang kết nối GPS để tìm đường...';
 try{
  const origin=currentPosition||await getCurrentGps();
  currentPosition=origin;
  const url=`https://router.project-osrm.org/route/v1/driving/${origin.lng},${origin.lat};${lng},${lat}?overview=full&geometries=geojson&steps=true`;
  const response=await fetch(url);
  if(!response.ok) throw new Error('Dịch vụ tìm đường hiện không phản hồi. Vui lòng thử lại sau.');
  const data=await response.json();
  if(data.code!=='Ok'||!data.routes?.length) throw new Error('Không tìm được tuyến đường phù hợp đến địa điểm này.');
  const route=data.routes[0];
  if(routeLayer){map.removeLayer(routeLayer);routeLayer=null;}
  if(routeStartMarker){map.removeLayer(routeStartMarker);routeStartMarker=null;}
  routeLayer=L.geoJSON(route.geometry,{style:{color:'#1769aa',weight:6,opacity:.88}}).addTo(map);
  routeStartMarker=L.circleMarker([origin.lat,origin.lng],{radius:8,color:'#fff',weight:3,fillColor:'#16834a',fillOpacity:1}).addTo(map).bindPopup('Vị trí xuất phát của bạn');
  document.querySelectorAll('.popup-route-toggle').forEach(btn=>{
   const p=places.find(item=>String(item.MaDiSan)===btn.dataset.routeId);
   if(p && Math.abs(Number(p.ViDo)-targetLat)<0.000001 && Math.abs(Number(p.KinhDo)-targetLng)<0.000001) btn.textContent='× Xóa đường đi';
  });
  map.fitBounds(routeLayer.getBounds(),{padding:[35,35]});
  const km=(route.distance/1000).toFixed(1);
  const mins=Math.max(1,Math.round(route.duration/60));
  const steps=(route.legs||[]).flatMap(leg=>leg.steps||[]).filter(s=>s.maneuver&&s.maneuver.type!=='arrive').slice(0,8).map(s=>s.name||'Tiếp tục di chuyển');
  statusEl.innerHTML=`<strong>Tuyến đến ${esc(label)}</strong><br>Quãng đường khoảng ${km} km · Thời gian ước tính ${mins} phút <details><summary>Xem các chặng đường</summary><ol>${steps.map(s=>`<li>${esc(s)}</li>`).join('')}</ol></details><small>Tuyến đường ô tô tham khảo từ OpenStreetMap/OSRM.</small>`;
 }catch(err){statusEl.textContent=err.message||'Không thể tạo tuyến đường.';}
}
window.startRouteTo=startRouteTo;
// Gợi ý tên di sản ngay khi gõ, không cần nhấn Enter
(() => {
 const input=document.getElementById('searchKeyword');
 const box=document.getElementById('publicSearchSuggestions');
 if(!input || !box) return;
 const normalize=value=>String(value||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/đ/g,'d').replace(/Đ/g,'D').toLowerCase();
 function render(){
  const q=input.value.trim();
  box.innerHTML='';
  if(q.length<1){box.classList.remove('show');return;}
  const nq=normalize(q);
  const matches=searchSuggestions.map(item=>({...item,score:(normalize(item.TenDiSan).startsWith(nq)?0:normalize(item.TenDiSan).includes(nq)?1:2)}))
   .filter(item=>item.score<2)
   .sort((a,b)=>a.score-b.score || String(a.TenDiSan).localeCompare(String(b.TenDiSan),'vi'))
   .slice(0,8);
  if(!matches.length){box.classList.remove('show');return;}
  matches.forEach(item=>{
   const a=document.createElement('a');
   a.href='index.php?q='+encodeURIComponent(item.TenDiSan);
   a.className='heritage-suggestion-item';
   a.textContent=item.TenDiSan;
   box.appendChild(a);
  });
  box.classList.add('show');
 }
 input.addEventListener('input',render);
 input.addEventListener('focus',render);
 document.addEventListener('click',e=>{if(!e.target.closest('.nav-search-tools'))box.classList.remove('show');});
 input.addEventListener('keydown',e=>{if(e.key==='Escape')box.classList.remove('show');});
})();

function setOrigin(lat,lng,label){
 searchOrigin={lat,lng,label};
 if(userMarker)map.removeLayer(userMarker);
 userMarker=L.marker([lat,lng],{title:label}).addTo(map).bindPopup(`<strong>${esc(label)}</strong>`);
 map.flyTo([lat,lng],15,{duration:1});
 userMarker.openPopup();
 if(nearbyCircle)map.removeLayer(nearbyCircle);
}
document.getElementById('locateMe').addEventListener('click',()=>{
 if(!navigator.geolocation){statusEl.textContent='Trình duyệt không hỗ trợ định vị GPS.';return;}
 statusEl.textContent='Đang xác định vị trí hiện tại...';
 navigator.geolocation.getCurrentPosition(pos=>{
  currentPosition={lat:pos.coords.latitude,lng:pos.coords.longitude};
  setOrigin(currentPosition.lat,currentPosition.lng,'Vị trí hiện tại của bạn');
  statusEl.textContent='Đã xác định vị trí hiện tại.';
 },err=>{statusEl.textContent='Không lấy được GPS. Hãy cho phép trình duyệt truy cập vị trí và dùng localhost hoặc HTTPS.';},{enableHighAccuracy:true,timeout:12000,maximumAge:30000});
});
function haversine(a,b){
 const R=6371000, rad=x=>x*Math.PI/180;
 const dLat=rad(b.lat-a.lat),dLon=rad(b.lng-a.lng);
 const x=Math.sin(dLat/2)**2+Math.cos(rad(a.lat))*Math.cos(rad(b.lat))*Math.sin(dLon/2)**2;
 return 2*R*Math.atan2(Math.sqrt(x),Math.sqrt(1-x));
}
function resetNearby(message='Đã đặt lại bộ lọc lân cận. Tất cả di sản có tọa độ đang được hiển thị.') {
 listItems.forEach(el=>el.classList.remove('nearby-hidden'));
 listItems.forEach(el=>el.classList.toggle('type-hidden', activeHeritageType !== 0 && Number(el.dataset.typeId) !== activeHeritageType));
 document.querySelector('.nearby-empty')?.remove();
 if(nearbyCircle){map.removeLayer(nearbyCircle);nearbyCircle=null;}
 markers.forEach(marker=>{const ll=marker.getLatLng(); marker.closePopup();});
 if(markers.size){const visible=[...markers.values()].filter(marker=>map.hasLayer(marker));if(visible.length){const group=L.featureGroup(visible);map.fitBounds(group.getBounds().pad(.12));}}
 statusEl.textContent=message;
}
document.getElementById('resetNearby').addEventListener('click',()=>resetNearby());
document.getElementById('nearbyButton').addEventListener('click',()=>{
 document.querySelector('.nearby-empty')?.remove();
 if(!searchOrigin){statusEl.textContent='Trước tiên hãy chọn “Vị trí hiện tại” hoặc chọn một di sản trên bản đồ.';return;}
 const radius=Number(document.getElementById('radiusSelect').value);
 const results=places.filter(p=>p.ViDo!==null && p.KinhDo!==null).map(p=>({...p,_distance:haversine(searchOrigin,{lat:Number(p.ViDo),lng:Number(p.KinhDo)})}))
  .filter(p=>Number.isFinite(p._distance) && p._distance<=radius && Number(p.MaDiSan)!==Number(searchOrigin.id||0))
  .sort((a,b)=>a._distance-b._distance);
 if(nearbyCircle)map.removeLayer(nearbyCircle);
 nearbyCircle=L.circle([searchOrigin.lat,searchOrigin.lng],{radius,color:'#247657',fillColor:'#65b995',fillOpacity:.08,weight:2}).addTo(map);
 listItems.forEach(el=>{const found=results.some(p=>Number(p.MaDiSan)===Number(el.dataset.id));el.classList.toggle('nearby-hidden',!found);});
 if(results.length){
  const bounds=nearbyCircle.getBounds();map.fitBounds(bounds,{padding:[25,25]});
  statusEl.textContent=`Tìm thấy ${results.length} di sản trong bán kính ${(radius/1000).toLocaleString('vi-VN')} km tính từ ${searchOrigin.label}.`;
  const first=results[0], marker=markers.get(Number(first.MaDiSan));
  if(marker) marker.bindPopup(popupHtml(first)+`<p class="distance-label">Cách điểm tìm kiếm ${(first._distance/1000).toFixed(2)} km</p>`).openPopup();
 } else {
  map.flyTo([searchOrigin.lat,searchOrigin.lng],14,{duration:.8});
  statusEl.textContent=`Không tìm thấy di sản nào trong bán kính ${(radius/1000).toLocaleString('vi-VN')} km. Hãy tăng bán kính hoặc nhấn “Đặt lại tìm gần đây” để xem lại tất cả.`;
  const list=document.getElementById('placeList');
  if(!list.querySelector('.nearby-empty')){const empty=document.createElement('div');empty.className='empty-state nearby-empty';empty.textContent='Không có di sản trong bán kính đã chọn.';list.appendChild(empty);}
 }
});
// Bộ lọc loại hình: chỉ hiển thị đúng nhóm di sản được chọn.
let activeHeritageType = <?= (int)$type ?>;
function applyHeritageTypeFilter(typeId) {
 activeHeritageType = Number(typeId || 0);
 document.querySelectorAll('.heritage-filter-chip').forEach(button => {
  button.classList.toggle('active', Number(button.dataset.typeId) === activeHeritageType);
  button.setAttribute('aria-pressed', Number(button.dataset.typeId) === activeHeritageType ? 'true' : 'false');
 });
 listItems.forEach(item => {
  const matchesType = activeHeritageType === 0 || Number(item.dataset.typeId) === activeHeritageType;
  item.classList.toggle('type-hidden', !matchesType);
 });
 markers.forEach((marker, id) => {
  const place = places.find(p => Number(p.MaDiSan) === id);
  const matchesType = activeHeritageType === 0 || Number(place?.MaLoai) === activeHeritageType;
  if (matchesType && !map.hasLayer(marker)) marker.addTo(map);
  if (!matchesType && map.hasLayer(marker)) marker.closePopup().remove();
 });
 const shown = [...markers.values()].filter(marker => map.hasLayer(marker));
 if (shown.length > 0) map.fitBounds(L.featureGroup(shown).getBounds().pad(.12));
}
document.querySelectorAll('.heritage-filter-chip').forEach(button => {
 button.addEventListener('click', () => applyHeritageTypeFilter(button.dataset.typeId));
});
applyHeritageTypeFilter(activeHeritageType);

const province=document.getElementById('filterProvince'), commune=document.getElementById('filterCommune');
function filterCommunes(){
 const provinceId=province.value;
 const hasProvince=provinceId && provinceId!=='0';
 const defaultOpt=commune.querySelector('option[value="0"]');
 if(defaultOpt){
  defaultOpt.textContent=hasProvince ? 'Tất cả xã/phường' : 'Chọn khu vực trước';
 }
 [...commune.options].forEach(option=>{
  if(option.value==='0'){
   option.hidden=false;
  } else {
   option.hidden=!hasProvince || option.dataset.province!==provinceId;
  }
 });
 commune.disabled=!hasProvince;
 if(!hasProvince || commune.selectedOptions[0]?.hidden){
  commune.value='0';
 }
}
province.addEventListener('change',filterCommunes);filterCommunes();
if(markers.size){const visible=[...markers.values()].filter(marker=>map.hasLayer(marker));if(visible.length){const group=L.featureGroup(visible);map.fitBounds(group.getBounds().pad(.12));}}
</script>
</body>
</html>
