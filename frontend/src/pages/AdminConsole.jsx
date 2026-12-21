import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useAuth } from '../contexts/AuthContext';
import { adminConsoleService } from '../services/adminConsoleService';
import { adminLocationService } from '../services/adminLocationService';
import { creditService } from '../services/creditService';
import { API_ORIGIN } from '../services/apiConfig';
import { Modal, Pagination as PageNavigation } from '../components';
import { CREDIT_PACKAGE_LABELS } from '../constants/labels';
import { PHOTO_ACCEPT, validatePhoto } from '../utils/photo';
import { locationImageUrl } from './locationUtils';
import './AdminConsole.css';

const SECTIONS = [
  ['dashboard', 'Tổng quan'],
  ['plans', 'Quản lý plan'],
  ['locations', 'Danh bạ địa điểm'],
  ['reports', 'Báo cáo nội dung'],
  ['users', 'Người dùng'],
  ['newbie-missions', 'Nhiệm vụ tân thủ'],
  ['catalog', 'Danh mục mini game'],
  ['affiliates', 'Affiliate'],
  ['ai', 'Thống kê AI'],
  ['audit', 'Nhật ký quản trị'],
];

const DASHBOARD_TABS = [
  ['plans', 'Kế hoạch'],
  ['community', 'Cộng đồng'],
  ['revenue', 'Tài chính'],
  ['queues', 'Chờ xử lý'],
];

const numberFormat = new Intl.NumberFormat('vi-VN');
const moneyFormat = new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND', maximumFractionDigits: 0 });
const dateValue = (date) => {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
};
const initialDateRange = () => {
  const end = new Date();
  const start = new Date(end);
  start.setDate(start.getDate() - 6);
  return { from: dateValue(start), to: dateValue(end) };
};
const isEnabled = (value) => value === true || value === 1 || value === '1';
const emptyGame = {
  name: '', description: '', min_players: 2, max_players: 8, min_minutes: 5, max_minutes: 30,
  cover_url: '', is_published: true, tags: [], rule_steps: [], tips: [], role_suggestions: null,
};
const emptyAffiliate = {
  location_id: '', mini_game_id: '', provider: '', link_type: 'hotel', title: '', image_url: '', price: '', url: '', active: true,
};

function displayDate(value) {
  if (!value) return '—';
  return new Date(`${value.replace(' ', 'T')}Z`).toLocaleString('vi-VN');
}

function parseJson(value, fallback) {
  if (typeof value !== 'string') return value ?? fallback;
  try {
    return JSON.parse(value);
  } catch {
    return fallback;
  }
}

function statusLabel(status) {
  return ({
    active: 'Đang hoạt động',
    hidden_by_admin: 'Đã ẩn',
    deleted: 'Đã xóa mềm',
    pending: 'Chờ duyệt',
    valid: 'Hợp lệ',
    invalid: 'Không hợp lệ',
    rewarded: 'Đã cộng lượt',
    approved: 'Đã duyệt',
    hidden: 'Đã ẩn',
    visible: 'Đang hiển thị',
    resolved: 'Đã xử lý',
    dismissed: 'Đã bỏ qua',
  })[status] || status || '—';
}

function BulkBar({ count, actions = [], busy, onClear }) {
  if (count === 0) return null;
  return (
    <div className="admin-bulk-bar">
      <strong>Đã chọn {count}</strong>
      <div>
        {actions.map((action) => (
          <button key={action.action} type="button" className={`btn btn-sm ${action.danger ? 'btn-danger' : 'btn-ghost'}`} disabled={busy} onClick={action.onClick}>{action.label}</button>
        ))}
        <button type="button" className="btn btn-ghost btn-sm" onClick={onClear}>Bỏ chọn</button>
      </div>
    </div>
  );
}

function MetricCard({ label, value, note }) {
  return (
    <article className="admin-metric-card">
      <span>{label}</span>
      <strong>{value}</strong>
      {note && <small>{note}</small>}
    </article>
  );
}

function TrendChart({ title, rows = [] }) {
  const values = rows.map((row) => Number(row.total));
  const max = Math.max(1, ...values);
  return (
    <section className="admin-panel">
      <h3>{title}</h3>
      {rows.length ? (
        <>
          <div className="admin-chart" role="img" aria-label={`${title}: ${rows.map((row) => `${row.period}: ${row.total}`).join(', ')}`}>
            {rows.map((row) => (
              <div className="admin-chart-column" key={row.period} title={`${row.period}: ${numberFormat.format(row.total)}`}>
                <span>{numberFormat.format(row.total)}</span>
                <i style={{ height: `${Math.max(4, (Number(row.total) / max) * 100)}%` }} />
                <small>{row.period}</small>
              </div>
            ))}
          </div>
          <div className="admin-chart-summary">{rows.length} mốc thời gian · giá trị lớn nhất {numberFormat.format(max)}</div>
        </>
      ) : <p className="admin-empty">Chưa có dữ liệu trong khoảng thời gian này.</p>}
    </section>
  );
}

function DataTable({ children, empty = 'Không có dữ liệu.' }) {
  return (
    <div className="admin-table-wrap">
      <table className="admin-table">
        {children}
      </table>
      {!children && <p className="admin-empty">{empty}</p>}
    </div>
  );
}

function GameForm({ game, onSave, onCancel, busy }) {
  const [form, setForm] = useState(game);
  const [stepsText, setStepsText] = useState((game.rule_steps || []).map((step) => `${step.title} | ${step.content}`).join('\n'));
  const [tipsText, setTipsText] = useState(Array.isArray(game.tips) ? game.tips.join('\n') : '');
  const [rolesText, setRolesText] = useState(game.role_suggestions ? JSON.stringify(game.role_suggestions, null, 2) : '');
  const [formError, setFormError] = useState('');
  const [photo, setPhoto] = useState(null);
  const [preview, setPreview] = useState('');
  const update = (key, value) => setForm((current) => ({ ...current, [key]: value }));

  useEffect(() => () => { if (preview) URL.revokeObjectURL(preview); }, [preview]);

  const choosePhoto = (event) => {
    const file = event.target.files?.[0] ?? null;
    try {
      validatePhoto(file);
      if (preview) URL.revokeObjectURL(preview);
      setPhoto(file);
      setPreview(file ? URL.createObjectURL(file) : '');
      setFormError('');
    } catch (error) {
      event.target.value = '';
      setFormError(error.message);
    }
  };

  const submit = (event) => {
    event.preventDefault();
    try {
      const rule_steps = stepsText.split('\n').map((line, index) => {
        const [title, ...content] = line.split('|');
        return { title: title.trim() || `Bước ${index + 1}`, content: content.join('|').trim() || title.trim() };
      }).filter((step) => step.content);
      onSave({
        ...form,
        cover_photo: photo,
        min_players: Number(form.min_players),
        max_players: Number(form.max_players),
        min_minutes: Number(form.min_minutes),
        max_minutes: Number(form.max_minutes),
        rule_steps,
        tips: tipsText.split('\n').map((tip) => tip.trim()).filter(Boolean),
        role_suggestions: rolesText.trim() ? JSON.parse(rolesText) : null,
      });
    } catch (error) {
      setFormError(error.message === 'Unexpected end of JSON input' ? 'JSON gợi ý vai trò không hợp lệ.' : error.message);
    }
  };

  const toggleTag = (tagType, value) => {
    setForm((current) => {
      const tags = Array.isArray(current.tags) ? current.tags : [];
      const exists = tags.some((tag) => tag?.tag_type === tagType && tag?.value === value);
      return {
        ...current,
        tags: exists
          ? tags.filter((tag) => !(tag?.tag_type === tagType && tag?.value === value))
          : [...tags, { tag_type: tagType, value }],
      };
    });
  };

  const TAG_LABELS = {
    none: 'Không cần dụng cụ',
    paper: 'Giấy bút',
    cards: 'Bài, thẻ',
    phone: 'Điện thoại',
    ball: 'Bóng, đồ chơi',
    car: 'Trên xe',
    table: 'Quanh bàn ăn',
    room: 'Trong phòng',
    outdoor: 'Ngoài trời',
  };

  return (
    <form className="admin-form admin-panel" onSubmit={submit}>
      <div className="admin-panel-head">
        <h3>{game.id ? 'Chỉnh sửa mini game' : 'Tạo mini game'}</h3>
        <button className="btn btn-ghost btn-sm" type="button" onClick={onCancel}>Đóng</button>
      </div>
      {formError && <p className="inline-error">{formError}</p>}
      <div className="admin-form-grid">
        <label>Tên<input required maxLength="255" value={form.name} onChange={(event) => update('name', event.target.value)} /></label>
        <label>
          Ảnh bìa từ máy
          <input type="file" accept={PHOTO_ACCEPT} onChange={choosePhoto} />
          <small>JPG, PNG hoặc WebP · tối đa 5 MB</small>
        </label>
        <label>Mức người chơi thấp nhất<input type="number" min="1" value={form.min_players} onChange={(event) => update('min_players', event.target.value)} /></label>
        <label>Mức người chơi cao nhất<input type="number" min="1" value={form.max_players} onChange={(event) => update('max_players', event.target.value)} /></label>
        <label>Thời lượng thấp nhất (phút)<input type="number" min="1" value={form.min_minutes} onChange={(event) => update('min_minutes', event.target.value)} /></label>
        <label>Thời lượng cao nhất (phút)<input type="number" min="1" value={form.max_minutes} onChange={(event) => update('max_minutes', event.target.value)} /></label>
        <label className="admin-form-wide">Mô tả<textarea rows="3" value={form.description || ''} onChange={(event) => update('description', event.target.value)} /></label>
        <label className="admin-form-wide">Luật chơi — mỗi dòng: Tiêu đề | Nội dung<textarea rows="4" value={stepsText} onChange={(event) => setStepsText(event.target.value)} /></label>
        <label>Mẹo chơi — mỗi dòng một mẹo<textarea rows="3" value={tipsText} onChange={(event) => setTipsText(event.target.value)} /></label>
        <label>Gợi ý vai trò (JSON)<textarea rows="3" value={rolesText} onChange={(event) => setRolesText(event.target.value)} /></label>
      </div>
      {(preview || form.cover_url) && (
        <div className="admin-mini-game-cover-preview">
          <img
            src={preview || (form.cover_url.startsWith('/') ? `${API_ORIGIN}${form.cover_url}` : form.cover_url)}
            alt="Xem trước ảnh bìa mini game"
          />
        </div>
      )}
      <div className="admin-tag-options">
        <strong>Dụng cụ</strong>
        {['none', 'paper', 'cards', 'phone', 'ball'].map((value) => (
          <label key={value}><input type="checkbox" checked={(form.tags || []).some((tag) => tag.tag_type === 'equipment' && tag.value === value)} onChange={() => toggleTag('equipment', value)} /><span>{TAG_LABELS[value]}</span></label>
        ))}
        <strong>Không gian</strong>
        {['car', 'table', 'room', 'outdoor'].map((value) => (
          <label key={value}><input type="checkbox" checked={(form.tags || []).some((tag) => tag.tag_type === 'setting' && tag.value === value)} onChange={() => toggleTag('setting', value)} /><span>{TAG_LABELS[value]}</span></label>
        ))}
      </div>
      <button className="btn btn-primary" type="submit" disabled={busy}>{busy ? 'Đang lưu…' : 'Lưu mini game'}</button>
    </form>
  );
}

export default function AdminConsole() {
  const { user } = useAuth();
  const [searchParams, setSearchParams] = useSearchParams();
  const requestedSection = searchParams.get('section') || 'dashboard';
  const section = SECTIONS.some(([id]) => id === requestedSection) ? requestedSection : 'dashboard';
  const isSuperadmin = user?.groups?.includes('superadmin');
  const [data, setData] = useState(null);
  const [loadedKey, setLoadedKey] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [grantError, setGrantError] = useState('');
  const [dashboardTab, setDashboardTab] = useState('plans');
  const [grantingUser, setGrantingUser] = useState(null);
  const [grantPackage, setGrantPackage] = useState('credits_1');
  const [grantNote, setGrantNote] = useState('');
  const [queryInput, setQueryInput] = useState('');
  const [query, setQuery] = useState('');
  const [newbieEmails, setNewbieEmails] = useState('');
  const [newbieAwardResults, setNewbieAwardResults] = useState([]);
  const [status, setStatus] = useState('');
  const [page, setPage] = useState(1);
  const [refreshKey, setRefreshKey] = useState(0);
  const [dateRange, setDateRange] = useState(initialDateRange);
  const { from, to } = dateRange;
  const [groupBy, setGroupBy] = useState('day');
  const [editingGame, setEditingGame] = useState(null);
  const [editingAffiliate, setEditingAffiliate] = useState(null);
  const [editingLocationPhoto, setEditingLocationPhoto] = useState(null);
  const [locationPhoto, setLocationPhoto] = useState(null);
  const [locationPhotoError, setLocationPhotoError] = useState('');
  const [affiliateForm, setAffiliateForm] = useState(emptyAffiliate);
  const [selectedIds, setSelectedIds] = useState([]);
  const [duplicateLocations, setDuplicateLocations] = useState(null);
  const [duplicateLoading, setDuplicateLoading] = useState(false);
  const requestKey = JSON.stringify([section, query, status, page, from, to, groupBy, refreshKey]);
  const loading = loadedKey !== requestKey;

  useEffect(() => {
    let active = true;
    const filters = { q: query, status, page, per_page: 20 };
    let request;
    if (section === 'dashboard' || section === 'ai') {
      request = adminConsoleService.dashboard({ from, to, group_by: groupBy });
    } else if (section === 'plans') request = adminConsoleService.plans(filters);
    else if (section === 'locations') request = adminConsoleService.locations(filters);
    else if (section === 'users') request = adminConsoleService.users(filters);
    else if (section === 'newbie-missions') request = adminConsoleService.newbieMissions(filters);
    else if (section === 'reports') request = adminConsoleService.reports(filters);
    else if (section === 'catalog') request = adminConsoleService.catalog(filters);
    else if (section === 'affiliates') request = adminConsoleService.affiliates(filters);
    else if (section === 'audit') request = adminConsoleService.audit(filters);
    else request = Promise.resolve(null);

    request.then((result) => { if (active) { setData(result); setError(''); } })
      .catch((cause) => { if (active) setError(cause.message || 'Không thể tải dữ liệu quản trị.'); })
      .finally(() => { if (active) setLoadedKey(requestKey); });
    return () => { active = false; };
  }, [section, query, status, page, from, to, groupBy, refreshKey, requestKey]);

  const pagination = data?.pagination;
  const rows = data?.items || [];
  const runAction = async (action, successMessage) => {
    setBusy(true);
    setError('');
    setNotice('');
    try {
      await action();
      if (successMessage) window.alert(successMessage);
      setRefreshKey((key) => key + 1);
    } catch (cause) {
      setError(cause.message || 'Không thể hoàn tất thao tác.');
    } finally {
      setBusy(false);
    }
  };
  const setSection = (next) => {
    setSearchParams(next === 'dashboard' ? {} : { section: next });
    setQuery('');
    setQueryInput('');
    setStatus('');
    setPage(1);
    setSelectedIds([]);
    setNewbieAwardResults([]);
    setEditingGame(null);
    setGrantingUser(null);
    setEditingLocationPhoto(null);
    setLocationPhoto(null);
  };
  useEffect(() => {
    setSelectedIds([]);
  }, [section, page, query, status]);

  const toggleSelected = (id) => {
    setSelectedIds((current) => current.includes(id)
      ? current.filter((value) => value !== id)
      : [...current, id]);
  };
  const toggleAll = () => {
    const visibleIds = rows.map((row) => row.id);
    setSelectedIds((current) => visibleIds.every((id) => current.includes(id))
      ? current.filter((id) => !visibleIds.includes(id))
      : [...new Set([...current, ...visibleIds])]);
  };
  const bulkAction = (action, label) => {
    if (selectedIds.length === 0) return;
    if (action === 'hard_delete' && !window.confirm(`Xóa vĩnh viễn ${selectedIds.length} mục đã chọn khỏi database? Thao tác này không thể hoàn tác.`)) return;
    let note = '';
    if (section === 'plans' && action === 'hide') {
      const reason = askNote('Lý do ẩn các plan đã chọn:');
      if (reason === null) return;
      note = reason;
    }
    if (section === 'users' && action === 'suspend') {
      const reason = askNote('Lý do khóa các tài khoản đã chọn:');
      if (reason === null) return;
      note = reason;
    }
    if (section === 'reports' && action === 'hide') {
      const reportNote = askNote('Ghi chú xử lý các báo cáo đã chọn:');
      if (reportNote === null) return;
      note = reportNote;
    }
    runAction(async () => {
      if (section === 'plans') await adminConsoleService.bulkPlans(selectedIds, action, note);
      else if (section === 'locations') await adminConsoleService.bulkLocations(selectedIds, action);
      else if (section === 'reports') await adminConsoleService.bulkReports(selectedIds, action, note);
      else if (section === 'users') await adminConsoleService.bulkUsers(selectedIds, action, note);
      else if (section === 'catalog') await adminConsoleService.bulkCatalog(selectedIds, action);
      setSelectedIds([]);
    }, label);
  };
  const search = (event) => {
    event.preventDefault();
    setPage(1);
    setQuery(queryInput.trim());
  };
  const askNote = (title) => window.prompt(title, '') ?? null;
  const openLocationDuplicates = async () => {
    setDuplicateLoading(true);
    setError('');
    try {
      setDuplicateLocations(await adminConsoleService.locationDuplicates());
    } catch (cause) {
      setError(cause.message || 'Không thể kiểm tra địa điểm trùng.');
    } finally {
      setDuplicateLoading(false);
    }
  };
  const chooseLocationPhoto = (event) => {
    const file = event.target.files?.[0] ?? null;
    try {
      validatePhoto(file);
      setLocationPhoto(file);
      setLocationPhotoError('');
    } catch (cause) {
      event.target.value = '';
      setLocationPhoto(null);
      setLocationPhotoError(cause.message);
    }
  };
  const saveLocationPhoto = async (event) => {
    event.preventDefault();
    if (!editingLocationPhoto || !locationPhoto) {
      setLocationPhotoError('Vui lòng chọn ảnh mới.');
      return;
    }
    setBusy(true);
    setLocationPhotoError('');
    setError('');
    setNotice('');
    try {
      await adminLocationService.uploadCover(editingLocationPhoto.id, locationPhoto);
      setNotice(`Đã cập nhật ảnh cho địa điểm "${editingLocationPhoto.name}".`);
      setEditingLocationPhoto(null);
      setLocationPhoto(null);
      setRefreshKey((key) => key + 1);
    } catch (cause) {
      setLocationPhotoError(cause.message || 'Không thể cập nhật ảnh địa điểm.');
    } finally {
      setBusy(false);
    }
  };
  const reportAction = (report, action) => {
    if (!window.confirm(action === 'hide' ? 'Ẩn nội dung này và xử lý báo cáo?' : 'Bỏ qua báo cáo này?')) return;
    const note = askNote('Ghi chú xử lý (không bắt buộc):');
    if (note === null) return;
    runAction(() => adminConsoleService.resolveReport(report.id, action, note));
  };
  const reviewNewbieMission = (person, nextStatus) => runAction(
    () => adminConsoleService.reviewNewbieMission(person.user_id, nextStatus),
    nextStatus === 'valid' ? 'Đã đánh dấu tài khoản hợp lệ.' : 'Đã đánh dấu tài khoản không hợp lệ.',
  );
  const awardNewbieCredits = async (event) => {
    event.preventDefault();
    const emails = newbieEmails.split(/[\n,;]+/).map((email) => email.trim()).filter(Boolean);
    if (emails.length === 0) {
      setError('Nhập ít nhất một Gmail để xử lý.');
      return;
    }
    setBusy(true);
    setError('');
    setNotice('');
    setNewbieAwardResults([]);
    try {
      const result = await adminConsoleService.awardNewbieMissions(emails);
      setNewbieAwardResults(result.results || []);
      const awarded = (result.results || []).filter((item) => item.status === 'awarded').length;
      setNotice(`Đã cộng lượt cho ${awarded} tài khoản hợp lệ; các email còn lại có lý do bên dưới.`);
      setRefreshKey((key) => key + 1);
    } catch (cause) {
      setError(cause.message || 'Không thể xử lý danh sách Gmail.');
    } finally {
      setBusy(false);
    }
  };
  const saveGame = ({ cover_photo: coverPhoto, ...form }) => runAction(async () => {
    const saved = await adminConsoleService.saveCatalog(form, editingGame?.id);
    const gameId = editingGame?.id || saved?.id;
    if (coverPhoto && gameId) {
      await adminConsoleService.uploadCatalogPhoto(gameId, coverPhoto);
    }
    setEditingGame(null);
  }, 'Đã lưu mini game.');
  const saveAffiliate = (event) => {
    event.preventDefault();
    const payload = {
      ...affiliateForm,
      location_id: affiliateForm.location_id ? Number(affiliateForm.location_id) : null,
      mini_game_id: affiliateForm.mini_game_id ? Number(affiliateForm.mini_game_id) : null,
      price: affiliateForm.price === '' ? null : Number(affiliateForm.price),
    };
    runAction(async () => {
      await adminConsoleService.saveAffiliate(payload, editingAffiliate?.id);
      setEditingAffiliate(null);
      setAffiliateForm(emptyAffiliate);
    }, 'Đã lưu liên kết affiliate.');
  };

  const trendData = data?.plan_trend || [];
  const groupOptions = [
    ['day', 'Theo ngày'],
    ['month', 'Theo tháng'],
    ['year', 'Theo năm'],
  ];

  const grantUserCredits = async (event) => {
    event.preventDefault();
    if (!grantingUser) return;
    setBusy(true);
    setGrantError('');
    setNotice('');
    try {
      const result = await creditService.grantUserCredits(grantingUser.id, grantPackage, grantNote.trim());
      setNotice(`Đã cộng ${numberFormat.format(result.credits)} lượt. Số dư mới: ${numberFormat.format(result.balance)} lượt.`);
      setGrantingUser(null);
      setGrantNote('');
      setRefreshKey((key) => key + 1);
    } catch (cause) {
      setGrantError(cause.message || 'Không thể cộng lượt cho người dùng.');
    } finally {
      setBusy(false);
    }
  };
  const navigateDashboardTab = (event, index) => {
    let nextIndex = index;
    if (event.key === 'ArrowRight') nextIndex = (index + 1) % DASHBOARD_TABS.length;
    else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + DASHBOARD_TABS.length) % DASHBOARD_TABS.length;
    else if (event.key === 'Home') nextIndex = 0;
    else if (event.key === 'End') nextIndex = DASHBOARD_TABS.length - 1;
    else return;
    event.preventDefault();
    const nextTab = DASHBOARD_TABS[nextIndex][0];
    setDashboardTab(nextTab);
    document.getElementById(`dashboard-tab-${nextTab}`)?.focus();
  };

  return (
    <div className="admin-console page-shell">
      <header className="admin-console-heading">
        <div>
          <span className="admin-eyebrow">CÙNG ĐI · QUẢN TRỊ</span>
          <h1>Trung tâm quản trị</h1>
          <p>Thống kê, kiểm duyệt và quản lý nội dung trên Cùng Đi.</p>
        </div>
        <div className="admin-shortcuts">
          <Link className="btn btn-ghost btn-sm" to="/admin/locations">Duyệt địa điểm</Link>
          <Link className="btn btn-ghost btn-sm" to="/admin/credit-orders">Đối soát lượt</Link>
        </div>
      </header>

      <div className="admin-console-layout">
        <nav className="admin-sidebar" aria-label="Điều hướng quản trị">
          {SECTIONS.map(([id, label]) => (
            <button type="button" key={id} className={section === id ? 'is-active' : ''} aria-current={section === id ? 'page' : undefined} onClick={() => setSection(id)}>
              {label}
            </button>
          ))}
        </nav>

        <main className="admin-content">
          {(section === 'dashboard' || section === 'ai') && (
            <div className="admin-date-filters">
              <label>Từ ngày<input type="date" value={from} max={to} onChange={(event) => setDateRange((current) => ({ ...current, from: event.target.value }))} /></label>
              <label>Đến ngày<input type="date" value={to} min={from} onChange={(event) => setDateRange((current) => ({ ...current, to: event.target.value }))} /></label>
              <label>Nhóm dữ liệu<select value={groupBy} onChange={(event) => setGroupBy(event.target.value)}>{groupOptions.map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
            </div>
          )}

          {!['dashboard', 'ai'].includes(section) && (
            <form className="admin-list-filters" onSubmit={search}>
              <label className="admin-search">Tìm kiếm<input value={queryInput} onChange={(event) => setQueryInput(event.target.value)} placeholder="Nhập từ khóa…" /></label>
              {section === 'plans' && (
                <label>Trạng thái<select value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); }}>
                  <option value="">Tất cả</option>
                  {['active', 'hidden_by_admin', 'deleted']
                    .map((value) => <option value={value} key={value}>{statusLabel(value)}</option>)}
                </select></label>
              )}
              {section === 'newbie-missions' && (
                <label>Trạng thái xác minh<select value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); }}>
                  <option value="">Tất cả</option>
                  {['pending', 'valid', 'invalid', 'rewarded']
                    .map((value) => <option value={value} key={value}>{statusLabel(value)}</option>)}
                </select></label>
              )}
              <button className="btn btn-primary btn-sm" type="submit">Tìm</button>
            </form>
          )}

          {error && <div className="inline-error" role="alert">{error}</div>}
          {notice && <div className="inline-success" role="status">{notice}</div>}
          {loading && <div className="admin-loading"><span className="loading-spinner" />Đang tải dữ liệu…</div>}

          {!loading && section === 'dashboard' && data && (
            <>
              <div className="admin-dashboard-tabs" role="tablist" aria-label="Nhóm thống kê tổng quan">
                {DASHBOARD_TABS.map(([id, label], index) => (
                  <button
                    type="button"
                    role="tab"
                    id={`dashboard-tab-${id}`}
                    aria-controls={`dashboard-panel-${id}`}
                    aria-selected={dashboardTab === id}
                    tabIndex={dashboardTab === id ? 0 : -1}
                    key={id}
                    onClick={() => setDashboardTab(id)}
                    onKeyDown={(event) => navigateDashboardTab(event, index)}
                  >{label}</button>
                ))}
              </div>
              {dashboardTab === 'plans' && (
                <section className="admin-dashboard-panel" role="tabpanel" id="dashboard-panel-plans" aria-labelledby="dashboard-tab-plans">
                  <div className="admin-metrics"><MetricCard label="Plan mới" value={numberFormat.format(data.summary.plans_created)} /></div>
                  <div className="admin-dashboard-grid">
                    <TrendChart title="Plan tạo mới" rows={trendData} />
                    <section className="admin-panel">
                      <h3>Plan được thích nhiều</h3>
                      <div className="admin-compact-list">{data.top_plans.map((plan) => <div key={plan.id}><strong>{plan.title}</strong><span>{plan.destination} · {numberFormat.format(plan.likes)} lượt thích</span></div>)}</div>
                      {!data.top_plans.length && <p className="admin-empty">Chưa có plan công khai trong khoảng thời gian này.</p>}
                    </section>
                    <section className="admin-panel">
                      <h3>Plan theo điểm đến</h3>
                      <div className="admin-compact-list">{data.destinations.map((destination) => <div key={`${destination.city_id}-${destination.destination}`}><strong>{destination.destination}</strong><span>{numberFormat.format(destination.plans)} plan</span></div>)}</div>
                      {!data.destinations.length && <p className="admin-empty">Chưa có dữ liệu.</p>}
                    </section>
                  </div>
                  <p className="admin-footnote">Không có số liệu lượt xem plan vì hệ thống chưa ghi nhận view tracking.</p>
                </section>
              )}
              {dashboardTab === 'community' && (
                <section className="admin-dashboard-panel" role="tabpanel" id="dashboard-panel-community" aria-labelledby="dashboard-tab-community">
                  <div className="admin-metrics">
                    <MetricCard label="Người dùng mới" value={numberFormat.format(data.summary.users_created)} />
                    <MetricCard label="Địa điểm đóng góp" value={numberFormat.format(data.summary.locations_contributed)} />
                    <MetricCard label="Bài mini game đóng góp" value={numberFormat.format(data.summary.minigame_posts)} />
                  </div>
                  <div className="admin-dashboard-grid">
                    <TrendChart title="Người dùng đăng ký" rows={data.user_trend} />
                    <section className="admin-panel">
                      <h3>Người dùng đóng góp nhiều</h3>
                      <div className="admin-compact-list">{data.contributors.map((person) => <div key={person.id}><strong>{person.display_name}</strong><span>{person.plans_created} plan · {person.locations_contributed} địa điểm · {person.minigames_contributed} mini game</span></div>)}</div>
                      {!data.contributors.length && <p className="admin-empty">Chưa có dữ liệu.</p>}
                    </section>
                  </div>
                </section>
              )}
              {dashboardTab === 'revenue' && (
                <section className="admin-dashboard-panel" role="tabpanel" id="dashboard-panel-revenue" aria-labelledby="dashboard-tab-revenue">
                  <div className="admin-metrics">
                    <MetricCard label="Doanh thu lượt" value={moneyFormat.format(data.summary.credit_revenue)} note={`${numberFormat.format(data.summary.paid_orders)} đơn thành công`} />
                  </div>
                  <div className="admin-dashboard-grid"><TrendChart title="Doanh thu theo thời gian (VND)" rows={data.credit_trend} /></div>
                </section>
              )}
              {dashboardTab === 'queues' && (
                <section className="admin-dashboard-panel" role="tabpanel" id="dashboard-panel-queues" aria-labelledby="dashboard-tab-queues">
                  <section className="admin-metrics admin-queue">
                    <MetricCard label="Báo cáo chờ xử lý" value={numberFormat.format(data.summary.pending_reports)} />
                    <MetricCard label="Đề xuất địa điểm" value={numberFormat.format(data.summary.pending_submissions)} />
                    <MetricCard label="Đánh giá chờ duyệt" value={numberFormat.format(data.summary.pending_reviews)} />
                    <MetricCard label="Bài mini game chờ duyệt" value={numberFormat.format(data.summary.pending_minigames)} />
                  </section>
                </section>
              )}
            </>
          )}

          {!loading && section === 'ai' && data && (
            <section className="admin-panel">
              <h2>Sử dụng AI</h2>
              <p className="admin-footnote">Chỉ hiển thị số liệu tổng hợp; nội dung hội thoại và dữ liệu plan không được đưa vào báo cáo.</p>
              <div className="admin-metrics">
                <MetricCard label="Tổng lượt gọi" value={numberFormat.format(data.summary.ai_requests)} />
                <MetricCard label="Tin nhắn AI" value={numberFormat.format(data.ai_messages.messages)} />
                <MetricCard label="Token đầu vào" value={numberFormat.format(data.ai_messages.input_tokens)} />
                <MetricCard label="Token đầu ra" value={numberFormat.format(data.ai_messages.output_tokens)} />
              </div>
              <DataTable>
                <thead><tr><th>Chế độ AI</th><th>Số lượt</th></tr></thead>
                <tbody>{data.ai_usage.map((item) => <tr key={item.kind}><td>{item.kind === 'draft' ? 'Smart Plan' : 'Trợ lý trong plan'}</td><td>{numberFormat.format(item.requests)}</td></tr>)}</tbody>
              </DataTable>
            </section>
          )}

          {!loading && section === 'plans' && (
            <section className="admin-panel">
              <h2>Quản lý plan <span className="admin-count">{numberFormat.format(pagination?.total || 0)}</span></h2>
              <BulkBar count={selectedIds.length} busy={busy} onClear={() => setSelectedIds([])} actions={[
                { action: 'hide', label: 'Ẩn đã chọn', onClick: () => bulkAction('hide', 'Đã ẩn các plan đã chọn.') },
                { action: 'restore', label: 'Khôi phục', onClick: () => bulkAction('restore', 'Đã khôi phục các plan đã chọn.') },
                { action: 'hard_delete', label: 'Xóa cứng', danger: true, onClick: () => bulkAction('hard_delete', 'Đã xóa cứng các plan đã chọn.') },
              ]} />
              <DataTable><thead><tr><th><input type="checkbox" aria-label="Chọn tất cả plan trên trang này" title="Chọn tất cả plan trên trang này" checked={rows.length > 0 && rows.every((row) => selectedIds.includes(row.id))} onChange={toggleAll} /></th><th>Plan</th><th>Chủ plan</th><th>Điểm đến</th><th>Loại</th><th>Riêng tư</th><th>Trạng thái</th><th>Thích</th><th>Thao tác</th></tr></thead>
                <tbody>{rows.map((plan) => <tr key={plan.id}><td><input type="checkbox" checked={selectedIds.includes(plan.id)} onChange={() => toggleSelected(plan.id)} aria-label={`Chọn plan ${plan.title}`} /></td><td><Link to={`/plans/${plan.id}`}>{plan.title}</Link><small>#{plan.id} · {displayDate(plan.created_at)}</small></td><td>{plan.owner_name}</td><td>{plan.destination || '—'}</td><td>{plan.plan_tier}{isEnabled(plan.is_official) ? ' · Official' : ''}</td><td><span className={`admin-visibility ${plan.visibility === 'public' ? 'is-public' : 'is-private'}`}>{plan.visibility === 'public' ? 'Public' : 'Private'}</span></td><td>{statusLabel(plan.status)}</td><td>{numberFormat.format(plan.likes)}</td><td className="admin-actions">
                  {plan.status === 'active' && <button className="btn btn-danger-ghost btn-sm" disabled={busy} onClick={() => { const reason = askNote('Lý do ẩn plan:'); if (reason !== null) runAction(() => adminConsoleService.hidePlan(plan.id, reason)); }}>Ẩn</button>}
                  {plan.status === 'hidden_by_admin' && <button className="btn btn-ghost btn-sm" disabled={busy} onClick={() => runAction(() => adminConsoleService.restorePlan(plan.id))}>Khôi phục</button>}
                  {plan.status !== 'deleted' && <button className="btn btn-ghost btn-sm" disabled={busy} onClick={() => runAction(() => adminConsoleService.setOfficial(plan.id, !isEnabled(plan.is_official)))}>{isEnabled(plan.is_official) ? 'Bỏ official' : 'Đặt official'}</button>}
                  <button className="btn btn-danger-ghost btn-sm" disabled={busy} onClick={() => {
                    if (window.confirm(`Xóa cứng plan "${plan.title}" khỏi database?`)) runAction(() => adminConsoleService.bulkPlans([plan.id], 'hard_delete'), 'Đã xóa cứng plan.');
                  }}>Xóa cứng</button>
                </td></tr>)}</tbody>
              </DataTable>
              <PageNavigation pagination={pagination} onChange={setPage} />
            </section>
          )}

          {!loading && section === 'locations' && (
            <section className="admin-panel">
              <div className="admin-panel-head"><div><h2>Danh bạ địa điểm</h2><p>Chỉ hiển thị địa điểm công khai đã được duyệt, không gồm dữ liệu OpenStreetMap.</p></div><div className="admin-actions"><button type="button" className="btn btn-ghost btn-sm" disabled={duplicateLoading} onClick={openLocationDuplicates}>{duplicateLoading ? 'Đang kiểm tra...' : 'Xem địa điểm trùng'}</button><Link className="btn btn-primary btn-sm" to="/admin/locations">Duyệt đề xuất, ảnh và chọn ảnh bìa</Link></div></div>
              <BulkBar count={selectedIds.length} busy={busy} onClear={() => setSelectedIds([])} actions={[
                { action: 'soft_hide', label: 'Ẩn mềm', onClick: () => bulkAction('soft_hide', 'Đã ẩn các địa điểm đã chọn.') },
                { action: 'restore', label: 'Công khai lại', onClick: () => bulkAction('restore', 'Đã công khai lại các địa điểm đã chọn.') },
                { action: 'hard_delete', label: 'Xóa cứng', danger: true, onClick: () => bulkAction('hard_delete', 'Đã xóa cứng các địa điểm đã chọn.') },
              ]} />
              <DataTable><thead><tr><th><input type="checkbox" aria-label="Chọn tất cả địa điểm trên trang này" title="Chọn tất cả địa điểm trên trang này" checked={rows.length > 0 && rows.every((row) => selectedIds.includes(row.id))} onChange={toggleAll} /></th><th>Địa điểm</th><th>Nguồn</th><th>Địa chỉ</th><th>Ảnh bìa</th><th>Trạng thái</th><th>Tạo lúc</th><th>Thao tác</th></tr></thead>
                <tbody>{rows.map((location) => <tr key={location.id}><td><input type="checkbox" checked={selectedIds.includes(location.id)} onChange={() => toggleSelected(location.id)} aria-label={`Chọn địa điểm ${location.name}`} /></td><td>{location.name}<small>#{location.id}</small></td><td>{location.provider}</td><td>{location.address || '—'}</td><td>{location.cover_url ? <a href={locationImageUrl(location.cover_url)} target="_blank" rel="noreferrer">Xem ảnh</a> : '—'}</td><td>{location.submission_status === 'approved' ? 'Đang công khai' : location.submission_status === 'pending' ? 'Chờ duyệt' : 'Đã ẩn'}{location.rejection_reason && <small>{location.rejection_reason}</small>}</td><td>{displayDate(location.created_at)}</td><td className="admin-actions">{location.submission_status === 'approved' && <button className="btn btn-ghost btn-sm" disabled={busy} onClick={() => { setEditingLocationPhoto(location); setLocationPhoto(null); setLocationPhotoError(''); }}>Đổi ảnh</button>}{location.submission_status === 'approved' ? <button className="btn btn-ghost btn-sm" disabled={busy} onClick={() => runAction(() => adminConsoleService.bulkLocations([location.id], 'soft_hide'), 'Đã ẩn địa điểm.')}>Ẩn mềm</button> : location.submission_status === 'rejected' ? <button className="btn btn-ghost btn-sm" disabled={busy} onClick={() => runAction(() => adminConsoleService.bulkLocations([location.id], 'restore'), 'Đã công khai lại địa điểm.')}>Công khai lại</button> : <Link className="btn btn-ghost btn-sm" to="/admin/locations?tab=submissions">Duyệt đề xuất</Link>}<button className="btn btn-danger-ghost btn-sm" disabled={busy} onClick={() => { if (window.confirm(`Xóa cứng địa điểm "${location.name}" khỏi database?`)) runAction(() => adminConsoleService.bulkLocations([location.id], 'hard_delete'), 'Đã xóa cứng địa điểm.'); }}>Xóa cứng</button></td></tr>)}</tbody>
              </DataTable>
              <PageNavigation pagination={pagination} onChange={setPage} />
            </section>
          )}

          {!loading && section === 'reports' && (
            <section className="admin-panel">
              <h2>Báo cáo nội dung <span className="admin-count">{numberFormat.format(pagination?.total || 0)}</span></h2>
              <BulkBar count={selectedIds.length} busy={busy} onClear={() => setSelectedIds([])} actions={[
                { action: 'hide', label: 'Ẩn & duyệt', onClick: () => bulkAction('hide', 'Đã ẩn nội dung và xử lý các báo cáo đã chọn.') },
                { action: 'dismiss', label: 'Không duyệt', onClick: () => bulkAction('dismiss', 'Đã bỏ qua các báo cáo đã chọn.') },
                { action: 'hard_delete', label: 'Xóa cứng', danger: true, onClick: () => bulkAction('hard_delete', 'Đã xóa cứng các báo cáo đã chọn.') },
              ]} />
              <DataTable><thead><tr><th><input type="checkbox" aria-label="Chọn tất cả báo cáo trên trang này" title="Chọn tất cả báo cáo trên trang này" checked={rows.length > 0 && rows.every((row) => selectedIds.includes(row.id))} onChange={toggleAll} /></th><th>Đối tượng</th><th>Nội dung bị báo cáo</th><th>Người báo cáo</th><th>Lý do</th><th>Ngày gửi</th><th>Thao tác</th></tr></thead>
                <tbody>{rows.map((report) => <tr key={report.id}><td><input type="checkbox" checked={selectedIds.includes(report.id)} onChange={() => toggleSelected(report.id)} aria-label={`Chọn báo cáo ${report.id}`} /></td><td>{report.target_type} #{report.target_id}</td><td>{report.target_summary}{report.location_name && <small>{report.location_name}</small>}</td><td>{report.reporter_name}</td><td>{report.reason}<small>{report.description}</small></td><td>{displayDate(report.created_at)}</td><td className="admin-actions"><button className="btn btn-danger-ghost btn-sm" disabled={busy} onClick={() => reportAction(report, 'hide')}>Ẩn & xử lý</button><button className="btn btn-ghost btn-sm" disabled={busy} onClick={() => reportAction(report, 'dismiss')}>Bỏ qua</button><button className="btn btn-danger-ghost btn-sm" disabled={busy} onClick={() => { if (window.confirm('Xóa cứng báo cáo này khỏi database?')) runAction(() => adminConsoleService.bulkReports([report.id], 'hard_delete'), 'Đã xóa cứng báo cáo.'); }}>Xóa cứng</button></td></tr>)}</tbody>
              </DataTable>
              <PageNavigation pagination={pagination} onChange={setPage} />
            </section>
          )}

          {!loading && section === 'users' && (
            <section className="admin-panel">
              <h2>Người dùng <span className="admin-count">{numberFormat.format(pagination?.total || 0)}</span></h2>
              <BulkBar count={selectedIds.length} busy={busy} onClear={() => setSelectedIds([])} actions={[
                { action: 'suspend', label: 'Khóa đã chọn', onClick: () => bulkAction('suspend', 'Đã khóa các tài khoản đã chọn.') },
                { action: 'restore', label: 'Mở khóa', onClick: () => bulkAction('restore', 'Đã mở khóa các tài khoản đã chọn.') },
                { action: 'hard_delete', label: 'Xóa cứng', danger: true, onClick: () => bulkAction('hard_delete', 'Đã xóa cứng các tài khoản đã chọn.') },
              ]} />
              <DataTable><thead><tr><th><input type="checkbox" aria-label="Chọn tất cả người dùng trên trang này" title="Chọn tất cả người dùng trên trang này" checked={rows.length > 0 && rows.every((row) => selectedIds.includes(row.id))} onChange={toggleAll} /></th><th>Tài khoản</th><th>Vai trò / trạng thái</th><th>Lượt Premium</th><th>Nhiệm vụ tân thủ</th><th>Đóng góp</th><th>Ngày tham gia</th><th>Thao tác</th></tr></thead>
                <tbody>{rows.map((person) => <tr key={person.id}><td><input type="checkbox" checked={selectedIds.includes(person.id)} onChange={() => toggleSelected(person.id)} aria-label={`Chọn người dùng ${person.username}`} /></td><td><strong>{person.display_name || person.username}</strong><small>{person.email || person.username} · #{person.id}</small></td><td>{person.groups.join(', ') || 'user'}<small>{person.is_banned ? `Đã khóa${person.status_message ? `: ${person.status_message}` : ''}` : 'Đang hoạt động'}</small></td><td><strong>{numberFormat.format(person.premium_credits)}</strong> lượt</td><td>{person.newbie_mission_completed_at ? 'Đã hoàn thành' : 'Chưa hoàn thành'}{person.newbie_mission_status && <small>{statusLabel(person.newbie_mission_status)}</small>}</td><td>{person.plans_created} plan · {person.locations_contributed} địa điểm · {person.minigames_contributed} mini game</td><td>{displayDate(person.created_at)}</td><td className="admin-actions">
                  <button className="btn btn-primary btn-sm" disabled={busy} onClick={() => { setGrantingUser(person); setGrantPackage('credits_1'); setGrantNote(''); setGrantError(''); }}>Cộng lượt</button>
                  {person.is_banned ? <button className="btn btn-ghost btn-sm" disabled={busy} onClick={() => runAction(() => adminConsoleService.restoreUser(person.id))}>Mở khóa</button> : <button className="btn btn-danger-ghost btn-sm" disabled={busy || person.groups.includes('superadmin')} onClick={() => { const reason = askNote('Lý do khóa tài khoản:'); if (reason !== null) runAction(() => adminConsoleService.suspendUser(person.id, reason)); }}>Khóa</button>}
                  {isSuperadmin && !person.groups.includes('superadmin') && <button className="btn btn-ghost btn-sm" disabled={busy} onClick={() => { const grant = !person.groups.includes('admin'); if (window.confirm(grant ? 'Cấp quyền admin cho tài khoản này?' : 'Thu hồi quyền admin?')) runAction(() => adminConsoleService.setAdminRole(person.id, grant)); }}>{person.groups.includes('admin') ? 'Thu hồi admin' : 'Cấp admin'}</button>}
                  <button className="btn btn-danger-ghost btn-sm" disabled={busy || person.groups.includes('superadmin')} onClick={() => { if (window.confirm(`Xóa cứng tài khoản "${person.username}" khỏi database?`)) runAction(() => adminConsoleService.bulkUsers([person.id], 'hard_delete'), 'Đã xóa cứng tài khoản.'); }}>Xóa cứng</button>
                </td></tr>)}</tbody>
              </DataTable>
              <PageNavigation pagination={pagination} onChange={setPage} />
            </section>
          )}

          {!loading && section === 'newbie-missions' && (
            <section className="admin-panel">
              <div className="admin-panel-head">
                <div>
                  <h2>Nhiệm vụ tân thủ <span className="admin-count">{numberFormat.format(pagination?.total || 0)}</span></h2>
                  <p>Xác minh thủ công theo Google Form. Chỉ Gmail đã xác minh trong tài khoản mới được nhận thưởng.</p>
                </div>
              </div>
              <form className="newbie-admin-award-form" onSubmit={awardNewbieCredits}>
                <label>Gmail cần cộng lượt (mỗi dòng hoặc ngăn bằng dấu phẩy)
                  <textarea rows="4" value={newbieEmails} onChange={(event) => setNewbieEmails(event.target.value)} placeholder="ten@gmail.com&#10;tenkhac@gmail.com" />
                </label>
                <button className="btn btn-primary btn-sm" disabled={busy}>
                  {busy ? 'Đang xử lý…' : 'Cộng 1 lượt cho Gmail hợp lệ'}
                </button>
              </form>
              {newbieAwardResults.length > 0 && (
                <div className="newbie-admin-award-results" role="status">
                  {newbieAwardResults.map((result, index) => (
                    <p key={`${result.email}-${index}`} className={result.status === 'awarded' ? 'is-awarded' : 'is-skipped'}>
                      <strong>{result.email}</strong> — {result.status === 'awarded'
                        ? `Đã cộng ${result.credits} lượt (số dư: ${result.balance})`
                        : `Bỏ qua: ${result.reason}`}
                    </p>
                  ))}
                </div>
              )}
              <DataTable><thead><tr><th>Tài khoản</th><th>Chứng nhận</th><th>Hoàn thành</th><th>Xác minh</th><th>Đã cộng lượt</th><th>Thao tác</th></tr></thead>
                <tbody>{rows.map((person) => <tr key={person.user_id}>
                  <td><strong>{person.display_name || person.username}</strong><small>{person.verified_email || 'Chưa có Gmail đã xác minh'} · #{person.user_id}</small></td>
                  <td>{person.certificate_code}</td>
                  <td>{displayDate(person.completed_at)}</td>
                  <td>{statusLabel(person.verification_status)}{person.reviewed_at && <small>{displayDate(person.reviewed_at)}</small>}</td>
                  <td>{person.rewarded_at ? displayDate(person.rewarded_at) : 'Chưa cộng'}</td>
                  <td className="admin-actions">
                    {person.verification_status !== 'rewarded' && (
                      <>
                        <button className="btn btn-primary btn-sm" disabled={busy} onClick={() => reviewNewbieMission(person, 'valid')}>Hợp lệ</button>
                        <button className="btn btn-ghost btn-sm" disabled={busy} onClick={() => reviewNewbieMission(person, 'invalid')}>Không hợp lệ</button>
                      </>
                    )}
                  </td>
                </tr>)}</tbody>
              </DataTable>
              <PageNavigation pagination={pagination} onChange={setPage} />
            </section>
          )}

          {!loading && section === 'catalog' && (
            <section className="admin-panel">
              <div className="admin-panel-head"><div><h2>Danh mục mini game</h2><p>Chỉnh sửa nội dung hoặc ẩn/hiện; dữ liệu không bị xóa.</p></div><button className="btn btn-primary btn-sm" onClick={() => setEditingGame({ ...emptyGame })}>Tạo mini game</button></div>
              {editingGame && <GameForm game={editingGame} busy={busy} onCancel={() => setEditingGame(null)} onSave={saveGame} />}
              <BulkBar count={selectedIds.length} busy={busy} onClear={() => setSelectedIds([])} actions={[
                { action: 'publish', label: 'Công khai', onClick: () => bulkAction('publish', 'Đã công khai các mini game đã chọn.') },
                { action: 'unpublish', label: 'Ẩn đã chọn', onClick: () => bulkAction('unpublish', 'Đã ẩn các mini game đã chọn.') },
                { action: 'hard_delete', label: 'Xóa cứng', danger: true, onClick: () => bulkAction('hard_delete', 'Đã xóa cứng các mini game đã chọn.') },
              ]} />
              <DataTable><thead><tr><th><input type="checkbox" aria-label="Chọn tất cả mini game trên trang này" title="Chọn tất cả mini game trên trang này" checked={rows.length > 0 && rows.every((row) => selectedIds.includes(row.id))} onChange={toggleAll} /></th><th>Mini game</th><th>Số người</th><th>Thời lượng</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
                <tbody>{rows.map((game) => <tr key={game.id}><td><input type="checkbox" checked={selectedIds.includes(game.id)} onChange={() => toggleSelected(game.id)} aria-label={`Chọn mini game ${game.name}`} /></td><td>{game.name}<small>#{game.id} · {game.description}</small></td><td>{game.min_players}–{game.max_players}</td><td>{game.min_minutes}–{game.max_minutes} phút</td><td>{isEnabled(game.is_published) ? 'Đang công khai' : 'Đã ẩn'}</td><td className="admin-actions"><button className="btn btn-ghost btn-sm" onClick={() => setEditingGame({ ...game, tips: parseJson(game.tips, []), role_suggestions: parseJson(game.role_suggestions, null) })}>Sửa</button><button className="btn btn-ghost btn-sm" disabled={busy} onClick={() => runAction(() => adminConsoleService.publishCatalog(game.id, !isEnabled(game.is_published)))}>{isEnabled(game.is_published) ? 'Ẩn' : 'Công khai'}</button><button className="btn btn-danger-ghost btn-sm" disabled={busy} onClick={() => { if (window.confirm(`Xóa cứng mini game "${game.name}" khỏi database?`)) runAction(() => adminConsoleService.bulkCatalog([game.id], 'hard_delete'), 'Đã xóa cứng mini game.'); }}>Xóa cứng</button></td></tr>)}</tbody>
              </DataTable>
              <PageNavigation pagination={pagination} onChange={setPage} />
            </section>
          )}

          {!loading && section === 'affiliates' && (
            <section className="admin-panel">
              <div className="admin-panel-head"><div><h2>Liên kết affiliate</h2><p>Bật/tắt liên kết mà không xóa dữ liệu.</p></div></div>
              <form className="admin-form admin-affiliate-form" onSubmit={saveAffiliate}>
                <div className="admin-form-grid">
                  <label>Loại liên kết<select value={affiliateForm.link_type} onChange={(event) => setAffiliateForm({ ...affiliateForm, link_type: event.target.value })}>{['hotel', 'ticket', 'transport', 'product'].map((value) => <option key={value} value={value}>{value}</option>)}</select></label>
                  <label>Địa điểm ID<input type="number" min="1" value={affiliateForm.location_id} onChange={(event) => setAffiliateForm({ ...affiliateForm, location_id: event.target.value, mini_game_id: '' })} /></label>
                  <label>Mini game ID<input type="number" min="1" value={affiliateForm.mini_game_id} onChange={(event) => setAffiliateForm({ ...affiliateForm, mini_game_id: event.target.value, location_id: '' })} /></label>
                  <label>Nhà cung cấp<input required maxLength="50" value={affiliateForm.provider} onChange={(event) => setAffiliateForm({ ...affiliateForm, provider: event.target.value })} /></label>
                  <label>Tiêu đề<input required maxLength="255" value={affiliateForm.title} onChange={(event) => setAffiliateForm({ ...affiliateForm, title: event.target.value })} /></label>
                  <label>URL<input required type="url" value={affiliateForm.url} onChange={(event) => setAffiliateForm({ ...affiliateForm, url: event.target.value })} /></label>
                  <label>Giá VND<input type="number" min="0" step="1" value={affiliateForm.price} onChange={(event) => setAffiliateForm({ ...affiliateForm, price: event.target.value })} /></label>
                  <label>URL hình ảnh<input type="url" value={affiliateForm.image_url} onChange={(event) => setAffiliateForm({ ...affiliateForm, image_url: event.target.value })} /></label>
                </div>
                <div className="admin-actions"><button className="btn btn-primary btn-sm" disabled={busy}>{editingAffiliate ? 'Lưu chỉnh sửa' : 'Tạo affiliate'}</button>{editingAffiliate && <button className="btn btn-ghost btn-sm" type="button" onClick={() => { setEditingAffiliate(null); setAffiliateForm(emptyAffiliate); }}>Hủy sửa</button>}</div>
              </form>
              <DataTable><thead><tr><th>Liên kết</th><th>Đối tượng</th><th>Loại</th><th>Giá</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
                <tbody>{rows.map((affiliate) => <tr key={affiliate.id}><td>{affiliate.title}<small>{affiliate.provider} · {affiliate.url}</small></td><td>{affiliate.location_name || affiliate.mini_game_name || `ID ${affiliate.location_id || affiliate.mini_game_id}`}</td><td>{affiliate.link_type}</td><td>{affiliate.price ? moneyFormat.format(affiliate.price) : '—'}</td><td>{isEnabled(affiliate.active) ? 'Đang bật' : 'Đã tắt'}</td><td className="admin-actions"><button className="btn btn-ghost btn-sm" onClick={() => { setEditingAffiliate(affiliate); setAffiliateForm({ ...affiliate, location_id: affiliate.location_id || '', mini_game_id: affiliate.mini_game_id || '', price: affiliate.price || '', active: isEnabled(affiliate.active) }); }}>Sửa</button><button className="btn btn-ghost btn-sm" disabled={busy} onClick={() => runAction(() => adminConsoleService.setAffiliateActive(affiliate.id, !isEnabled(affiliate.active)))}>{isEnabled(affiliate.active) ? 'Tắt' : 'Bật'}</button></td></tr>)}</tbody>
              </DataTable>
              <PageNavigation pagination={pagination} onChange={setPage} />
            </section>
          )}

          {!loading && section === 'audit' && (
            <section className="admin-panel">
              <h2>Nhật ký quản trị <span className="admin-count">{numberFormat.format(pagination?.total || 0)}</span></h2>
              <DataTable><thead><tr><th>Thời điểm</th><th>Người thao tác</th><th>Hành động</th><th>Đối tượng</th><th>Chi tiết</th></tr></thead>
                <tbody>{rows.map((event) => <tr key={event.id}><td>{displayDate(event.occurred_at)}</td><td>{event.actor_name} <small>#{event.actor_admin_user_id}</small></td><td>{event.action}</td><td>{event.target_type} #{event.target_id}</td><td><code>{event.metadata ? JSON.stringify(event.metadata) : '—'}</code></td></tr>)}</tbody>
              </DataTable>
              <PageNavigation pagination={pagination} onChange={setPage} />
            </section>
          )}

          {!loading && section === 'affiliates' && <p className="admin-footnote">Địa điểm phải là bản ghi có sẵn; không thể tạo địa điểm công khai từ trang này.</p>}
        </main>
      </div>
      {grantingUser && (
        <Modal title={`Cộng lượt cho ${grantingUser.display_name || grantingUser.username}`} onClose={() => setGrantingUser(null)}>
          <form className="admin-form" onSubmit={grantUserCredits}>
            {grantError && <div className="inline-error" role="alert">{grantError}</div>}
            <label>Gói lượt
              <select value={grantPackage} onChange={(event) => setGrantPackage(event.target.value)}>
                {Object.entries(CREDIT_PACKAGE_LABELS).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
              </select>
            </label>
            <label>Ghi chú (không bắt buộc)
              <textarea rows="3" maxLength="1000" value={grantNote} onChange={(event) => setGrantNote(event.target.value)} />
            </label>
            <div className="admin-actions">
              <button type="button" className="btn btn-ghost" onClick={() => setGrantingUser(null)}>Hủy</button>
              <button type="submit" className="btn btn-primary" disabled={busy}>{busy ? 'Đang cộng…' : 'Xác nhận cộng lượt'}</button>
            </div>
          </form>
        </Modal>
      )}
      {editingLocationPhoto && (
        <Modal title={`Thay ảnh: ${editingLocationPhoto.name}`} onClose={() => { setEditingLocationPhoto(null); setLocationPhoto(null); }} >
          <form className="admin-form" onSubmit={saveLocationPhoto}>
            {locationPhotoError && <div className="inline-error" role="alert">{locationPhotoError}</div>}
            {editingLocationPhoto.cover_url && (
              <div className="admin-mini-game-cover-preview">
                <img src={locationImageUrl(editingLocationPhoto.cover_url)} alt={`Ảnh hiện tại của ${editingLocationPhoto.name}`} />
              </div>
            )}
            <label>Ảnh mới từ máy
              <input type="file" accept={PHOTO_ACCEPT} onChange={chooseLocationPhoto} />
              <small>JPG, PNG hoặc WebP · tối đa 5 MB</small>
            </label>
            {locationPhoto && <p className="admin-footnote">Ảnh đã chọn: {locationPhoto.name}</p>}
            <div className="admin-actions">
              <button type="button" className="btn btn-ghost" onClick={() => { setEditingLocationPhoto(null); setLocationPhoto(null); }}>Hủy</button>
              <button type="submit" className="btn btn-primary" disabled={busy}>{busy ? 'Đang tải ảnh…' : 'Lưu ảnh mới'}</button>
            </div>
          </form>
        </Modal>
      )}
      {duplicateLocations && (
        <Modal title="Địa điểm trùng tên hoặc trùng vị trí" onClose={() => setDuplicateLocations(null)} wide>
          <div className="admin-location-duplicates">
            <p className="admin-footnote">
              Trùng tên: tên địa điểm chuẩn hóa giống nhau. Trùng vị trí: hai địa điểm công khai cách nhau không quá 300 mét.
            </p>
            <section>
              <h3>Trùng tên ({duplicateLocations.name_duplicates.length})</h3>
              {duplicateLocations.name_duplicates.length === 0 ? (
                <p className="admin-empty">Không phát hiện địa điểm trùng tên.</p>
              ) : duplicateLocations.name_duplicates.map((group) => (
                <div className="admin-duplicate-group" key={group.name}>
                  <strong>{group.name}</strong>
                  {group.locations.map((location) => (
                    <Link key={location.id} to={`/locations/${location.id}`} className="admin-duplicate-location">
                      <span>#{location.id} · {location.name}</span>
                      <small>{location.address || 'Chưa có địa chỉ'}</small>
                    </Link>
                  ))}
                </div>
              ))}
            </section>
            <section>
              <h3>Trùng vị trí ({duplicateLocations.position_duplicates.length})</h3>
              {duplicateLocations.position_duplicates.length === 0 ? (
                <p className="admin-empty">Không phát hiện địa điểm trùng vị trí.</p>
              ) : duplicateLocations.position_duplicates.map((group, index) => (
                <div className="admin-duplicate-group" key={`${group.locations[0].id}-${group.locations[1].id}-${index}`}>
                  <strong>Cách nhau khoảng {numberFormat.format(group.distance_m)} mét</strong>
                  {group.locations.map((location) => (
                    <Link key={location.id} to={`/locations/${location.id}`} className="admin-duplicate-location">
                      <span>#{location.id} · {location.name}</span>
                      <small>{location.address || 'Chưa có địa chỉ'} · {location.lat}, {location.lng}</small>
                    </Link>
                  ))}
                </div>
              ))}
            </section>
          </div>
        </Modal>
      )}
    </div>
  );
}
