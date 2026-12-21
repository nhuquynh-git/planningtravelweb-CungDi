import { useEffect, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { EmptyState, LoadingStatus, Modal } from '../components';
import Icon from '../components/Icons';
import Pagination from '../components/Pagination';
import SubmissionPhoto from '../components/SubmissionPhoto';
import { useAuth } from '../contexts/AuthContext';
import { locationService } from '../services/locationService';
import { getRecentLocationSearches, rememberLocationSearch } from '../utils/recentLocationSearches';
import { locationImageUrl, locationTypeLabel, formatRating } from './locationUtils';
import { adminLocationService } from '../services/adminLocationService';
import './Locations.css';

const TYPES = [
  { value: '', label: 'Tất cả' },
  { value: 'amenity', label: 'Ăn uống' },
  { value: 'tourism', label: 'Du lịch & lưu trú' },
  { value: 'leisure', label: 'Vui chơi' },
  { value: 'historic', label: 'Di tích' },
  { value: 'shop', label: 'Mua sắm' },
];

export default function Locations() {
  const { user, isAuthenticated } = useAuth();
  const navigate = useNavigate();
  const routeLocation = useLocation();
  const [activeTab, setActiveTab] = useState(routeLocation.state?.activeTab === 'mine' ? 'mine' : 'discover');
  const [query, setQuery] = useState('');
  const [recentSearches, setRecentSearches] = useState(() => getRecentLocationSearches());
  const [appliedQuery, setAppliedQuery] = useState('');
  const [providerClass, setProviderClass] = useState('');
  const [sort, setSort] = useState('newest');
  const [page, setPage] = useState(1);
  const [directory, setDirectory] = useState({ locations: [], pagination: { pages: 0, total: 0 } });
  const [submissions, setSubmissions] = useState([]);
  const [editingLocation, setEditingLocation] = useState(null);
  const [editForm, setEditForm] = useState({ name: '', address: '', description: '' });
  const [editBusy, setEditBusy] = useState(false);
  const [editError, setEditError] = useState('');
  const [loadedRequest, setLoadedRequest] = useState('');
  const [error, setError] = useState('');
  const requestKey = JSON.stringify([appliedQuery, providerClass, sort, page]);
  const loading = loadedRequest !== requestKey;
  const visibleTab = activeTab === 'mine' && isAuthenticated ? 'mine' : 'discover';
  const isAdmin = user?.groups?.some((group) => ['admin', 'superadmin'].includes(group));

  useEffect(() => {
    let active = true;
    locationService.directory({ q: appliedQuery, provider_class: providerClass, sort, page })
      .then((data) => {
        if (active) {
          setDirectory(data);
          setError('');
          setLoadedRequest(requestKey);
        }
      })
      .catch((err) => {
        if (active) {
          setError(err.message);
          setLoadedRequest(requestKey);
        }
      });
    return () => { active = false; };
  }, [appliedQuery, providerClass, sort, page, requestKey]);

  useEffect(() => {
    if (!isAuthenticated || visibleTab !== 'mine') return undefined;
    let active = true;
    locationService.mine()
      .then((data) => { if (active) setSubmissions(data.submissions ?? []); })
      .catch((err) => { if (active) setError(err.message); });
    return () => { active = false; };
  }, [isAuthenticated, visibleTab]);

  const searchDirectory = (event) => {
    event.preventDefault();
    const cleanedQuery = query.trim();
    setPage(1);
    setAppliedQuery(cleanedQuery);
    if (cleanedQuery) setRecentSearches(rememberLocationSearch(cleanedQuery));
  };

  const openLocationEditor = (location) => {
    setEditingLocation(location);
    setEditForm({
      name: location.name || '',
      address: location.address || '',
      description: location.description || '',
    });
    setEditError('');
  };

  const saveLocation = async (event) => {
    event.preventDefault();
    if (!editingLocation) return;
    setEditBusy(true);
    setEditError('');
    try {
      await adminLocationService.updateLocation(editingLocation.id, editForm);
      setEditingLocation(null);
      const data = await locationService.directory({ q: appliedQuery, provider_class: providerClass, sort, page });
      setDirectory(data);
    } catch (err) {
      setEditError(err.message);
    } finally {
      setEditBusy(false);
    }
  };

  return (
    <div className="page-shell locations-page">
      <header className="locations-heading">
        <div>
          <span className="section-eyebrow">CÙNG ĐI · ĐỊA ĐIỂM</span>
          <h1>Những nơi đáng ghé</h1>
          <p>Khám phá địa điểm qua chia sẻ và ảnh thực tế từ cộng đồng.</p>
        </div>
        <button type="button" className="btn btn-primary" onClick={() => {
          if (!isAuthenticated) return navigate('/login');
          navigate('/locations/suggest');
        }}>
          <Icon name="plus" size={17} /> Đề xuất địa điểm
        </button>
      </header>

      <div className="locations-toolbar">
        <div className="locations-tabs" role="tablist" aria-label="Danh sách địa điểm">
          <button type="button" role="tab" aria-selected={visibleTab === 'discover'} onClick={() => { setActiveTab('discover'); setError(''); }}>
            Khám phá
          </button>
          {isAuthenticated && (
            <button type="button" role="tab" aria-selected={visibleTab === 'mine'} onClick={() => { setActiveTab('mine'); setError(''); }}>
              Đề xuất của tôi
            </button>
          )}
        </div>
        {visibleTab === 'discover' && (
          <form className="locations-search" onSubmit={searchDirectory}>
            <Icon name="search" size={18} />
            <input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Tìm tên địa điểm hoặc khu vực" aria-label="Tìm địa điểm công khai" />
            <button type="submit" className="btn btn-primary">Tìm kiếm</button>
          </form>
        )}
      </div>
      {visibleTab === 'discover' && recentSearches.length > 0 && (
        <div className="recent-location-searches" aria-label="Tên địa điểm đã tìm gần đây">
          <span>Tìm gần đây:</span>
          {recentSearches.map((name) => (
            <button
              type="button"
              key={name}
              onClick={() => {
                setQuery(name);
                setPage(1);
                setAppliedQuery(name);
                setRecentSearches(rememberLocationSearch(name));
              }}
            >
              {name}
            </button>
          ))}
        </div>
      )}

      {error && <div className="inline-error" role="alert">{error}</div>}

      {visibleTab === 'discover' ? (
        <>
          <div className="locations-filters" aria-label="Lọc loại địa điểm">
            {TYPES.map((type) => (
              <button
                type="button"
                key={type.value || 'all'}
                className={`locations-filter ${providerClass === type.value ? 'is-active' : ''}`}
                aria-pressed={providerClass === type.value}
                onClick={() => { setProviderClass(type.value); setPage(1); }}
              >
                {type.label}
              </button>
            ))}
            <label className="locations-sort">
              <span>Sắp xếp</span>
              <select value={sort} onChange={(event) => { setSort(event.target.value); setPage(1); }}>
                <option value="newest">Mới duyệt</option>
                <option value="rating">Đánh giá cao</option>
                <option value="name">Tên A–Z</option>
              </select>
            </label>
          </div>

          {loading ? <LoadingStatus label="Đang tải địa điểm..." /> : (
            directory.locations.length === 0 ? (
              <EmptyState title="Chưa có địa điểm phù hợp" message="Thử từ khóa khác hoặc gửi đề xuất địa điểm mới." />
            ) : (
              <>
                <p className="locations-result-count">{directory.pagination.total} địa điểm đã được cộng đồng kiểm duyệt</p>
                <div className="location-grid">
                  {directory.locations.map((location) => (
                    <LocationCard
                      key={location.id}
                      location={location}
                      isAdmin={isAdmin}
                      onEdit={() => openLocationEditor(location)}
                    />
                  ))}
                </div>
                <Pagination pagination={{ ...directory.pagination, page }} onChange={setPage} />
              </>
            )
          )}
        </>
      ) : (
        <section className="location-submissions">
          <p className="location-private-note"><Icon name="lock" size={16} /> Đề xuất chờ duyệt hoặc bị từ chối chỉ bạn và admin xem được.</p>
          {submissions.length === 0 ? (
            <EmptyState title="Bạn chưa đề xuất địa điểm" message="Chọn vị trí từ OpenStreetMap, hoàn thiện thông tin và gửi admin duyệt để chia sẻ với cộng đồng." />
          ) : submissions.map((submission) => (
            <article key={submission.submission_id} className="location-submission-card">
              <div>
                <span className={`location-status status-${submission.status}`}>{STATUS_LABELS[submission.status]}</span>
                <h2>{submission.name}</h2>
                <p>{submission.address}</p>
                {submission.description && <p>{submission.description}</p>}
                {submission.rejection_reason && <p className="location-rejection-reason"><strong>Lý do:</strong> {submission.rejection_reason}</p>}
              </div>
              {submission.has_private_photo ? (
                <SubmissionPhoto submissionId={submission.submission_id} className="location-submission-card-photo" alt={`Ảnh đề xuất ${submission.name}`} />
              ) : submission.initial_photo_url ? (
                <img className="location-submission-card-photo" src={locationImageUrl(submission.initial_photo_url)} alt={`Ảnh địa điểm ${submission.name}`} />
              ) : null}
              {submission.status === 'rejected' && (
                <Link className="btn btn-ghost" to={`/locations/suggest/${submission.location_id}`}>Sửa và gửi lại</Link>
              )}
              {submission.status === 'approved' && (
                <Link className="btn btn-ghost" to={`/locations/${submission.location_id}`}>Xem công khai</Link>
              )}
            </article>
          ))}
        </section>
      )}

      {editingLocation && (
        <Modal title="Chỉnh sửa địa điểm công khai" onClose={() => setEditingLocation(null)} wide>
          <form onSubmit={saveLocation}>
            <label className="field"><span>Tên địa điểm *</span>
              <input required maxLength="150" value={editForm.name} onChange={(event) => setEditForm((current) => ({ ...current, name: event.target.value }))} />
            </label>
            <label className="field"><span>Địa chỉ</span>
              <input maxLength="500" value={editForm.address} onChange={(event) => setEditForm((current) => ({ ...current, address: event.target.value }))} />
            </label>
            <label className="field"><span>Mô tả</span>
              <textarea rows="5" maxLength="2000" value={editForm.description} onChange={(event) => setEditForm((current) => ({ ...current, description: event.target.value }))} />
            </label>
            {editError && <p className="location-form-error" role="alert">{editError}</p>}
            <div className="modal-actions">
              <button type="button" className="btn btn-ghost" onClick={() => setEditingLocation(null)}>Hủy</button>
              <button type="submit" className="btn btn-primary" disabled={editBusy}>{editBusy ? 'Đang lưu...' : 'Lưu thay đổi'}</button>
            </div>
          </form>
        </Modal>
      )}

    </div>
  );
}

function LocationCard({ location, isAdmin, onEdit }) {
  const photo = locationImageUrl(location.cover_photo_url);
  return (
    <article className="location-card">
      <Link to={`/locations/${location.id}`} className="location-card-main">
        <div className={`location-card-image ${photo ? '' : 'has-fallback'}`}>
          {photo ? <img src={photo} alt={`Ảnh cộng đồng tại ${location.name}`} loading="lazy" /> : <Icon name="pin" size={34} />}
          <span className="location-card-type">{locationTypeLabel(location)}</span>
        </div>
        <div className="location-card-content">
          <div className="location-card-title"><h2>{location.name}</h2><Icon name="back" size={16} /></div>
          <p className="location-card-address"><Icon name="pin" size={13} /> {location.address || 'Chưa có địa chỉ'}</p>
          <div className="location-card-rating">
            <span aria-label={`${formatRating(location.rating_avg)} trên 5 sao`}>★ {formatRating(location.rating_avg)}</span>
            <small>{Number(location.rating_count) ? `${location.rating_count} đánh giá` : 'Chưa có đánh giá'}</small>
          </div>
        </div>
      </Link>
      {isAdmin && (
        <button type="button" className="location-card-edit btn btn-ghost btn-sm" onClick={onEdit}>
          <Icon name="edit" size={15} /> Chỉnh sửa
        </button>
      )}
    </article>
  );
}

const STATUS_LABELS = {
  pending: 'Chờ duyệt',
  approved: 'Đã công khai',
  rejected: 'Chưa được duyệt',
};
