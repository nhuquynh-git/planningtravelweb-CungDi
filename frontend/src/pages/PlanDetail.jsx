import { useCallback, useEffect, useState } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import Icon from '../components/Icons';
import { Modal, LoadingStatus, EmptyState } from '../components';
import { planService } from '../services/planService';
import { locationService } from '../services/locationService';
import { CATEGORIES, TRAVEL_MODES } from '../constants/enums';
import {
  CATEGORY_LABELS, TRAVEL_MODE_LABELS, PLAN_TYPE_LABELS,
  VISIBILITY_LABELS, formatVnd,
} from '../constants/labels';
import { PHOTO_ACCEPT, validatePhoto } from '../utils/photo';

export default function PlanDetail() {
  const { id } = useParams();
  const navigate = useNavigate();
  const [plan, setPlan] = useState(null);
  const [cost, setCost] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [pickerRoute, setPickerRoute] = useState(null);
  const [editingItem, setEditingItem] = useState(null);
  const [editingRoute, setEditingRoute] = useState(null);
  const [editingPlan, setEditingPlan] = useState(false);
  const [deleting, setDeleting] = useState(null);
  const [drag, setDrag] = useState(null);

  const fetchData = useCallback(() => Promise.all([planService.detail(id), planService.cost(id)])
    .then(([p, c]) => { setPlan(p); setCost(c); })
    .catch((err) => setError(err.message))
    .finally(() => setLoading(false)), [id]);
  const load = () => { setLoading(true); return fetchData(); };
  useEffect(() => { fetchData(); }, [fetchData]);

  const run = async (fn) => {
    try { await fn(); setError(''); load(); }
    catch (err) { setError(err.message); }
  };

  const toggleVisibility = () => run(() => planService.setVisibility(id, plan.visibility === 'public' ? 'private' : 'public'));
  const removePlan = () => run(async () => { await planService.remove(id); navigate('/my-plans'); });
  const changePhoto = async (event) => {
    const file = event.target.files?.[0];
    try {
      validatePhoto(file);
      await run(() => planService.uploadPhoto(id, file));
    } catch (err) {
      setError(err.message);
    } finally {
      event.target.value = '';
    }
  };

  if (loading) return <div className="page-shell"><LoadingStatus label="Đang tải plan..." /></div>;
  if (error && !plan) return <div className="page-shell"><div className="inline-error">{error}</div></div>;
  if (!plan) return null;

  const apiOrigin = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8001/api').replace(/\/api\/?$/, '');
  const photoSrc = plan.plan_photo_url
    ? (plan.plan_photo_url.startsWith('/') ? apiOrigin + plan.plan_photo_url : plan.plan_photo_url)
    : '';

  return (
    <div className="page-shell detail-page">
      <button type="button" className="back-link" onClick={() => navigate(-1)}>
        <Icon name="back" size={18} /> Quay lại
      </button>
      {error && <div className="inline-error">{error}</div>}

      {(photoSrc || plan.can_edit) && (
        <section className="detail-cover-section">
          {photoSrc && <img className="detail-cover-photo" src={photoSrc} alt="Ảnh bìa plan" onError={(e) => { e.currentTarget.style.display = 'none'; }} />}
          {plan.can_edit && (
            <label className="field detail-photo-field">
              <span>Đổi ảnh bìa (jpg/png/webp, tối đa 5MB)</span>
              <input type="file" accept={PHOTO_ACCEPT} onChange={changePhoto} />
            </label>
          )}
        </section>
      )}

      <div className="detail-head">
        <div>
          <h2>{plan.title}</h2>
          <p>{plan.description || 'Chưa có mô tả.'}</p>
          <div className="badge-row">
            <span className="badge">{PLAN_TYPE_LABELS[plan.type] || plan.type}</span>
            <span className="badge">{plan.destination || plan.destination_name}</span>
            <span className="badge badge-teal"><Icon name="calendar" size={14} /> {plan.start_date || '—'} → {plan.end_date || '—'}</span>
            <span className={`badge ${plan.visibility === 'public' ? 'badge-public' : ''}`}>
              {plan.visibility === 'public' ? <Icon name="globe" size={14} /> : <Icon name="lock" size={14} />}
              {VISIBILITY_LABELS[plan.visibility]}
            </span>
          </div>
        </div>
        {plan.can_edit && (
          <div className="detail-actions">
            <button type="button" className="btn btn-sm btn-ghost" onClick={() => setEditingPlan(true)}><Icon name="edit" size={16} /> Sửa plan</button>
            <button type="button" className="btn btn-sm btn-ghost" onClick={toggleVisibility}>
              <Icon name={plan.visibility === 'public' ? 'lock' : 'globe'} size={16} />
              Chuyển {plan.visibility === 'public' ? 'riêng tư' : 'công khai'}
            </button>
            <button type="button" className="btn btn-sm btn-danger-ghost" onClick={() => setDeleting({ type: 'plan' })}><Icon name="trash" size={16} /> Xóa</button>
          </div>
        )}
      </div>

      <section className="detail-section">
        <h3>Lịch trình</h3>
        <p className="page-hint">Kéo thả hoặc dùng mũi tên để sắp xếp địa điểm trong từng route.</p>
        <div className="route-grid">
          {plan.routes.map((route) => (
            <article key={route.id} className="route-card">
              <div className="route-head">
                <strong>{route.name}</strong>
                {plan.can_edit && (
                  <span className="route-tools">
                    <button type="button" className="icon-button" aria-label="Sửa route" onClick={() => setEditingRoute(route)}><Icon name="edit" size={16} /></button>
                    <button type="button" className="icon-button" aria-label="Xóa route" onClick={() => setDeleting({ type: 'route', id: route.id })}><Icon name="trash" size={16} /></button>
                  </span>
                )}
              </div>
              <div className="route-items">
                {route.items.length === 0 && <p className="route-empty">Chưa có địa điểm</p>}
                {route.items.map((item, index) => (
                  <div
                    key={item.id}
                    className={`route-item ${drag?.id === item.id ? 'is-dragging' : ''}`}
                    draggable={plan.can_edit}
                    onDragStart={() => setDrag({ id: item.id, routeId: route.id })}
                    onDragOver={(e) => e.preventDefault()}
                    onDrop={() => {
                      if (!plan.can_edit || !drag || drag.routeId !== route.id) return;
                      const ids = route.items.map((i) => i.id).filter((iid) => iid !== drag.id);
                      ids.splice(index, 0, drag.id);
                      run(() => planService.reorder(route.id, ids));
                      setDrag(null);
                    }}
                  >
                    <span className="route-thumb" aria-hidden="true">{CATEGORY_LABELS[item.category]?.slice(0, 1) || 'Đ'}</span>
                    <div className="route-item-info">
                      <strong>{item.location_name}</strong>
                      <small>{CATEGORY_LABELS[item.category] || item.category} · {formatVnd(item.estimated_cost)}</small>
                    </div>
                    {plan.can_edit && (
                      <span className="item-tools">
                        {index > 0 && <button type="button" className="icon-button" aria-label="Di lên" onClick={() => {
                          const ids = route.items.map((i) => i.id);
                          [ids[index - 1], ids[index]] = [ids[index], ids[index - 1]];
                          run(() => planService.reorder(route.id, ids));
                        }}><Icon name="up" size={15} /></button>}
                        {index < route.items.length - 1 && <button type="button" className="icon-button" aria-label="Di xuống" onClick={() => {
                          const ids = route.items.map((i) => i.id);
                          [ids[index + 1], ids[index]] = [ids[index], ids[index + 1]];
                          run(() => planService.reorder(route.id, ids));
                        }}><Icon name="down" size={15} /></button>}
                        <button type="button" className="icon-button" aria-label="Sửa địa điểm" onClick={() => setEditingItem(item)}><Icon name="edit" size={15} /></button>
                        <button type="button" className="icon-button" aria-label="Xóa địa điểm" onClick={() => setDeleting({ type: 'item', id: item.id })}><Icon name="trash" size={15} /></button>
                      </span>
                    )}
                  </div>
                ))}
              </div>
              {plan.can_edit && (
                <button type="button" className="route-add" onClick={() => setPickerRoute(route)}>
                  <Icon name="plus" size={16} /> Thêm địa điểm
                </button>
              )}
            </article>
          ))}
          {plan.can_edit && (
            <button type="button" className="route-add-card" onClick={() => run(() => planService.addRoute(id, {}))}>
              <Icon name="plus" size={20} /> Thêm route
            </button>
          )}
        </div>
        {plan.routes.length === 0 && <EmptyState title="Chưa có route" message="Thêm route để bắt đầu lịch trình." />}
      </section>

      <section className="detail-section">
        <h3>Bảng chi phí dự tính</h3>
        <p className="page-hint">Chi phí dự tính tính theo đầu người. Chi phí thực tế chỉ dành cho Premium.</p>
        <div className="cost-table-wrap">
          <table className="cost-table">
            <thead><tr><th>STT</th><th>Địa điểm</th><th>Mục</th><th>Cả nhóm</th><th>Mỗi người</th></tr></thead>
            <tbody>
              {(cost?.items ?? []).map((item, index) => (
                <tr key={item.id}>
                  <td>{index + 1}</td>
                  <td>{item.location_name}</td>
                  <td>{CATEGORY_LABELS[item.category] || item.category}</td>
                  <td>{formatVnd(item.actual_cost ?? 0)}</td>
                  <td><strong>{formatVnd(item.estimated_cost ?? 0)}</strong></td>
                </tr>
              ))}
            </tbody>
            <tfoot>
              <tr><td colSpan="3">Tổng chi phí dự tính (mỗi người)</td><td>—</td><td><strong>{formatVnd(cost?.estimated_total_cost ?? 0)}</strong></td></tr>
            </tfoot>
          </table>
        </div>
      </section>

      {pickerRoute && (
        <LocationPicker
          route={pickerRoute}
          onClose={() => setPickerRoute(null)}
          onAdded={() => { setPickerRoute(null); load(); }}
          setError={setError}
        />
      )}
      {editingItem && (
        <ItemEditor item={editingItem} onClose={() => setEditingItem(null)} onSaved={() => { setEditingItem(null); load(); }} setError={setError} />
      )}
      {editingRoute && (
        <RouteEditor route={editingRoute} onClose={() => setEditingRoute(null)} onSaved={() => { setEditingRoute(null); load(); }} setError={setError} />
      )}
      {editingPlan && (
        <PlanEditor plan={plan} onClose={() => setEditingPlan(false)} onSaved={() => { setEditingPlan(false); load(); }} setError={setError} />
      )}
      {deleting && (
        <Modal title="Xác nhận xóa" onClose={() => setDeleting(null)}>
          <p>Bạn có chắc muốn xóa {deleting.type === 'plan' ? 'plan này' : deleting.type === 'route' ? 'route này' : 'địa điểm này'}?</p>
          <div className="modal-actions">
            <button type="button" className="btn btn-ghost" onClick={() => setDeleting(null)}>Hủy</button>
            <button type="button" className="btn btn-danger" onClick={() => run(async () => {
              if (deleting.type === 'plan') return removePlan();
              if (deleting.type === 'route') await planService.removeRoute(deleting.id);
              else await planService.removeItem(deleting.id);
              setDeleting(null);
            })}>Xóa</button>
          </div>
        </Modal>
      )}
    </div>
  );
}

function LocationPicker({ route, onClose, onAdded, setError }) {
  const [query, setQuery] = useState('');
  const [results, setResults] = useState([]);
  const [selected, setSelected] = useState(null);
  const [form, setForm] = useState({ category: 'an_uong', estimated_cost: 0, is_anchor: false, travel_mode: 'motorbike' });
  const [busy, setBusy] = useState(false);

  const search = async () => {
    try { setResults(await locationService.search(query)); }
    catch (err) { setError(err.message); }
  };

  const add = async () => {
    if (!selected) return;
    setBusy(true);
    try {
      await planService.addItem(route.id, { location_id: selected.id, ...form });
      onAdded();
    } catch (err) { setError(err.message); } finally { setBusy(false); }
  };

  return (
    <Modal title={`Thêm địa điểm · ${route.name}`} onClose={onClose} wide>
      <div className="picker-row">
        <input value={query} onChange={(e) => setQuery(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && search()} placeholder="Tìm địa điểm, ví dụ: Vũng Tàu" aria-label="Tìm địa điểm" />
        <button type="button" className="btn btn-primary btn-sm" onClick={search}><Icon name="search" size={16} /> Tìm kiếm</button>
      </div>
      <div className="picker-results">
        {results.map((place) => (
          <button key={place.id || place.provider_place_id} type="button" className={`picker-item ${selected?.id === place.id ? 'is-selected' : ''}`} onClick={() => setSelected(place)}>
            <Icon name="pin" size={18} />
            <span><strong>{place.name}</strong><small>{place.address}</small></span>
          </button>
        ))}
      </div>
      {selected && (
        <div className="picker-form">
          <strong>Thông tin thêm cho route</strong>
          <div className="two-cols">
            <label className="field"><span>Mục</span><select value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })}>
              {CATEGORIES.map((c) => <option key={c} value={c}>{CATEGORY_LABELS[c]}</option>)}
            </select></label>
            <label className="field"><span>Phương tiện</span><select value={form.travel_mode} onChange={(e) => setForm({ ...form, travel_mode: e.target.value })}>
              {TRAVEL_MODES.map((m) => <option key={m} value={m}>{TRAVEL_MODE_LABELS[m]}</option>)}
            </select></label>
          </div>
          <label className="field"><span>Chi phí dự tính / người (VND)</span><input type="number" min="0" value={form.estimated_cost} onChange={(e) => setForm({ ...form, estimated_cost: Number(e.target.value) })} /></label>
          <label className="check-line"><input type="checkbox" checked={form.is_anchor} onChange={(e) => setForm({ ...form, is_anchor: e.target.checked })} /> Đặt làm điểm mốc</label>
          <div className="modal-actions">
            <button type="button" className="btn btn-ghost" onClick={() => setSelected(null)}>Chọn địa điểm khác</button>
            <button type="button" className="btn btn-primary" disabled={busy} onClick={add}>{busy ? 'Đang thêm...' : 'Thêm vào route'}</button>
          </div>
        </div>
      )}
    </Modal>
  );
}

function ItemEditor({ item, onClose, onSaved, setError }) {
  const [form, setForm] = useState({
    category: item.category, travel_mode: item.travel_mode,
    estimated_cost: item.estimated_cost ?? 0, actual_cost: item.actual_cost ?? '',
    note: item.note || '', is_anchor: !!item.is_anchor,
  });
  const save = async () => {
    try {
      await planService.updateItem(item.id, { ...form, actual_cost: form.actual_cost === '' ? null : Number(form.actual_cost) });
      onSaved();
    } catch (err) { setError(err.message); }
  };
  return (
    <Modal title="Sửa địa điểm" onClose={onClose}>
      <div className="two-cols">
        <label className="field"><span>Mục</span><select value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })}>
          {CATEGORIES.map((c) => <option key={c} value={c}>{CATEGORY_LABELS[c]}</option>)}
        </select></label>
        <label className="field"><span>Phương tiện</span><select value={form.travel_mode} onChange={(e) => setForm({ ...form, travel_mode: e.target.value })}>
          {TRAVEL_MODES.map((m) => <option key={m} value={m}>{TRAVEL_MODE_LABELS[m]}</option>)}
        </select></label>
      </div>
      <label className="field"><span>Chi phí dự tính / người</span><input type="number" min="0" value={form.estimated_cost} onChange={(e) => setForm({ ...form, estimated_cost: Number(e.target.value) })} /></label>
      <label className="field"><span>Chi phí thực tế cả nhóm (Premium)</span><input type="number" min="0" value={form.actual_cost} onChange={(e) => setForm({ ...form, actual_cost: e.target.value })} /></label>
      <label className="field"><span>Ghi chú</span><textarea rows="2" value={form.note} onChange={(e) => setForm({ ...form, note: e.target.value })} /></label>
      <label className="check-line"><input type="checkbox" checked={form.is_anchor} onChange={(e) => setForm({ ...form, is_anchor: e.target.checked })} /> Đặt làm điểm mốc</label>
      <div className="modal-actions"><button type="button" className="btn btn-ghost" onClick={onClose}>Hủy</button><button type="button" className="btn btn-primary" onClick={save}>Lưu</button></div>
    </Modal>
  );
}

function RouteEditor({ route, onClose, onSaved, setError }) {
  const [name, setName] = useState(route.name);
  const [day, setDay] = useState(route.day_number ?? 1);
  const save = async () => {
    try { await planService.updateRoute(route.id, { name, day_number: Number(day) }); onSaved(); }
    catch (err) { setError(err.message); }
  };
  return (
    <Modal title="Sửa route" onClose={onClose}>
      <label className="field"><span>Tên route</span><input value={name} onChange={(e) => setName(e.target.value)} /></label>
      <label className="field"><span>Ngày thứ</span><input type="number" min="1" value={day} onChange={(e) => setDay(e.target.value)} /></label>
      <div className="modal-actions"><button type="button" className="btn btn-ghost" onClick={onClose}>Hủy</button><button type="button" className="btn btn-primary" onClick={save}>Lưu</button></div>
    </Modal>
  );
}

function PlanEditor({ plan, onClose, onSaved, setError }) {
  const [form, setForm] = useState({
    title: plan.title, destination: plan.destination || plan.destination_name || '',
    description: plan.description || '', start_date: plan.start_date || '', end_date: plan.end_date || '',
  });
  const save = async () => {
    try {
      await planService.update(plan.id, { ...form, start_date: form.start_date || null, end_date: form.end_date || null });
      onSaved();
    } catch (err) { setError(err.message); }
  };
  return (
    <Modal title="Sửa plan" onClose={onClose}>
      <label className="field"><span>Tên plan</span><input value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} /></label>
      <label className="field"><span>Điểm đến</span><input value={form.destination} onChange={(e) => setForm({ ...form, destination: e.target.value })} /></label>
      <label className="field"><span>Mô tả</span><textarea rows="3" value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} /></label>
      <div className="two-cols">
        <label className="field"><span>Ngày bắt đầu</span><input type="date" value={form.start_date} onChange={(e) => setForm({ ...form, start_date: e.target.value })} /></label>
        <label className="field"><span>Ngày kết thúc</span><input type="date" value={form.end_date} onChange={(e) => setForm({ ...form, end_date: e.target.value })} /></label>
      </div>
      <div className="modal-actions"><button type="button" className="btn btn-ghost" onClick={onClose}>Hủy</button><button type="button" className="btn btn-primary" onClick={save}>Lưu</button></div>
    </Modal>
  );
}
