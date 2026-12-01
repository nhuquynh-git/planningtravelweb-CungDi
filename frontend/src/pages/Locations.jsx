import { useEffect, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { Modal, EmptyState, LoadingStatus } from '../components';
import Icon from '../components/Icons';
import SubmissionPhoto from '../components/SubmissionPhoto';
import { useAuth } from '../contexts/AuthContext';
import { locationService } from '../services/locationService';
import { locationImageUrl, locationTypeLabel, formatRating } from './locationUtils';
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
  const { isAuthenticated } = useAuth();
  const navigate = useNavigate();
  const routeLocation = useLocation();
  const [activeTab, setActiveTab] = useState(routeLocation.state?.activeTab === 'mine' ? 'mine' : 'discover');
  const [query, setQuery] = useState('');
  const [appliedQuery, setAppliedQuery] = useState('');
  const [providerClass, setProviderClass] = useState('');
  const [sort, setSort] = useState('newest');
  const [page, setPage] = useState(1);
  const [directory, setDirectory] = useState({ locations: [], pagination: { pages: 0, total: 0 } });
  const [submissions, setSubmissions] = useState([]);
  const [loadedRequest, setLoadedRequest] = useState('');
  const [error, setError] = useState('');
  const [suggestionOpen, setSuggestionOpen] = useState(false);
  const [suggestionQuery, setSuggestionQuery] = useState('');
  const [searchResults, setSearchResults] = useState([]);
  const [selectedLocation, setSelectedLocation] = useState(null);
  const [suggestionBusy, setSuggestionBusy] = useState(false);
  const [suggestionError, setSuggestionError] = useState('');
  const requestKey = JSON.stringify([appliedQuery, providerClass, sort, page]);
  const loading = loadedRequest !== requestKey;
  const visibleTab = activeTab === 'mine' && isAuthenticated ? 'mine' : 'discover';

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
    setPage(1);
    setAppliedQuery(query.trim());
  };

  const searchOsm = async (event) => {
    event.preventDefault();
    setSuggestionError('');
    setSelectedLocation(null);
    setSuggestionBusy(true);
    try {
      setSearchResults(await locationService.search(suggestionQuery.trim()));
    } catch (err) {
      setSuggestionError(err.message);
    } finally {
      setSuggestionBusy(false);
    }
  };

  const continueSuggestion = () => {
    if (!selectedLocation) return;
    navigate(`/locations/suggest/${selectedLocation.id}`);
  };

  const closeSuggestion = () => {
    setSuggestionOpen(false);
    setSuggestionError('');
    setSelectedLocation(null);
    setSearchResults([]);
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
          setSuggestionOpen(true);
          setSuggestionError('');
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
                  {directory.locations.map((location) => <LocationCard key={location.id} location={location} />)}
                </div>
                {directory.pagination.pages > 1 && (
                  <nav className="locations-pagination" aria-label="Phân trang địa điểm">
                    <button type="button" className="btn btn-ghost" disabled={page <= 1} onClick={() => setPage((value) => value - 1)}>Trước</button>
                    <span>Trang {page} / {directory.pagination.pages}</span>
                    <button type="button" className="btn btn-ghost" disabled={page >= directory.pagination.pages} onClick={() => setPage((value) => value + 1)}>Tiếp</button>
                  </nav>
                )}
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

      {suggestionOpen && (
        <Modal title="Đề xuất địa điểm công khai" onClose={closeSuggestion} wide>
          <p className="location-modal-hint">Tìm trên OpenStreetMap rồi chọn đúng địa điểm. Admin sẽ duyệt trước khi địa điểm xuất hiện công khai.</p>
          <form className="location-osm-search" onSubmit={searchOsm}>
            <label htmlFor="osm-location-search">Tên địa điểm hoặc địa chỉ</label>
            <div>
              <input id="osm-location-search" value={suggestionQuery} onChange={(event) => setSuggestionQuery(event.target.value)} placeholder="Ví dụ: Bãi Sau, Vũng Tàu" required />
              <button type="submit" className="btn btn-primary" disabled={suggestionBusy || !suggestionQuery.trim()}>
                {suggestionBusy ? 'Đang tìm...' : 'Tìm trên bản đồ'}
              </button>
            </div>
          </form>
          {suggestionError && <p className="location-form-error" role="alert">{suggestionError}</p>}
          <div className="location-osm-results">
            {searchResults.map((result) => (
              <button
                type="button"
                key={result.id || result.provider_place_id}
                className={`location-osm-result ${selectedLocation?.id === result.id ? 'is-selected' : ''}`}
                aria-pressed={selectedLocation?.id === result.id}
                onClick={() => setSelectedLocation(result)}
              >
                <Icon name="pin" size={18} />
                <span><strong>{result.name}</strong><small>{result.address}</small></span>
                <small>{locationTypeLabel(result)}</small>
              </button>
            ))}
          </div>
          {selectedLocation && (
            <div className="location-submit-preview">
              <span className="location-status status-pending">Chờ admin duyệt</span>
              <strong>{selectedLocation.name}</strong>
              <p>{selectedLocation.address}</p>
              <p className="location-private-note"><Icon name="lock" size={15} /> Hãy hoàn thiện tên, mô tả và ảnh ở bước tiếp theo. Chỉ bạn và admin xem được trước khi duyệt.</p>
            </div>
          )}
          <div className="modal-actions">
            <button type="button" className="btn btn-ghost" onClick={closeSuggestion}>Hủy</button>
            <button type="button" className="btn btn-primary" disabled={!selectedLocation || suggestionBusy} onClick={continueSuggestion}>
              Tiếp tục nhập thông tin
            </button>
          </div>
        </Modal>
      )}
    </div>
  );
}

function LocationCard({ location }) {
  const photo = locationImageUrl(location.cover_photo_url);
  return (
    <Link to={`/locations/${location.id}`} className="location-card">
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
  );
}

const STATUS_LABELS = {
  pending: 'Chờ duyệt',
  approved: 'Đã công khai',
  rejected: 'Chưa được duyệt',
};
