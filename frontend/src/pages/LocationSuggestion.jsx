import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { LoadingStatus } from '../components';
import SubmissionPhoto from '../components/SubmissionPhoto';
import Icon from '../components/Icons';
import { locationService } from '../services/locationService';
import { getRecentLocationSearches, rememberLocationSearch } from '../utils/recentLocationSearches';
import { PHOTO_ACCEPT, validatePhoto } from '../utils/photo';
import { locationTypeLabel } from './locationUtils';
import { parseCoordinatePair } from './coordinateUtils';
import './Locations.css';

export default function LocationSuggestion() {
  const { locationId } = useParams();
  const [context, setContext] = useState(null);
  const [loadedId, setLoadedId] = useState('');
  const [error, setError] = useState('');

  useEffect(() => {
    if (!locationId) return undefined;
    let active = true;
    locationService.suggestionContext(locationId)
      .then((data) => {
        if (active) {
          setContext(data);
          setLoadedId(locationId);
          setError('');
        }
      })
      .catch((err) => {
        if (active) {
          setError(err.message);
          setLoadedId(locationId);
        }
      });
    return () => { active = false; };
  }, [locationId]);

  if (!locationId) return <SuggestionForm context={null} />;
  if (loadedId !== locationId) return <div className="page-shell"><LoadingStatus label="Đang tải vị trí..." /></div>;
  if (error || !context) {
    return (
      <div className="page-shell">
        <div className="inline-error" role="alert">{error || 'Không thể tải thông tin vị trí.'}</div>
        <Link className="back-link" to="/locations">Quay lại danh sách địa điểm</Link>
      </div>
    );
  }

  return <SuggestionForm key={locationId} context={context} lockedLocation />;
}

function SuggestionForm({ context, lockedLocation = false }) {
  const navigate = useNavigate();
  const submission = context?.submission;
  const [location, setLocation] = useState(context?.location ?? null);
  const [inputMethod, setInputMethod] = useState(context?.location?.provider === 'manual' ? 'manual' : 'osm');
  const [query, setQuery] = useState('');
  const [recentSearches, setRecentSearches] = useState(() => getRecentLocationSearches());
  const [searchResults, setSearchResults] = useState([]);
  const [publicSearchResults, setPublicSearchResults] = useState([]);
  const [searchBusy, setSearchBusy] = useState(false);
  const [searchError, setSearchError] = useState('');
  const [coordinateText, setCoordinateText] = useState(
    context?.location?.lat != null && context?.location?.lng != null
      ? `${context.location.lat}, ${context.location.lng}`
      : ''
  );
  const [manualAddress, setManualAddress] = useState(submission?.proposed_address || '');
  const [name, setName] = useState(submission?.proposed_name || context?.location?.name || '');
  const [description, setDescription] = useState(submission?.description || '');
  const [photo, setPhoto] = useState(null);
  const [preview, setPreview] = useState('');
  const [removePhoto, setRemovePhoto] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => () => { if (preview) URL.revokeObjectURL(preview); }, [preview]);

  const searchLocations = async (event) => {
    event.preventDefault();
    const cleanedQuery = query.trim();
    setSearchBusy(true);
    setSearchError('');
    setSearchResults([]);
    setPublicSearchResults([]);
    setLocation(null);
    try {
      const result = await locationService.searchSuggestion(cleanedQuery);
      setSearchResults(result.locations ?? []);
      setPublicSearchResults(result.publicLocations ?? []);
      if (cleanedQuery) setRecentSearches(rememberLocationSearch(cleanedQuery));
      if ((result.locations ?? []).length === 0) setSearchError('Không tìm thấy vị trí. Thử tên khu vực hoặc địa chỉ khác.');
    } catch (searchRequestError) {
      setSearchError(searchRequestError.message);
    } finally {
      setSearchBusy(false);
    }
  };

  const changeInputMethod = (method) => {
    setInputMethod(method);
    setLocation(null);
    setSearchResults([]);
    setSearchError('');
    setError('');
    setName('');
    setDescription('');
    setPhoto(null);
    setPreview('');
    setRemovePhoto(false);
  };

  const selectLocation = (nextLocation) => {
    const normalize = (value) => (value || '').toLocaleLowerCase('vi').replace(/\s+/g, ' ').trim();
    const existing = publicSearchResults.find((publicLocation) =>
      normalize(publicLocation.name) === normalize(nextLocation.name)
      || (normalize(nextLocation.address).length > 0
        && normalize(publicLocation.address).includes(normalize(nextLocation.address).slice(0, 20)))
    );
    if (existing) {
      setLocation(null);
      setError(`Địa điểm "${existing.name}" đã công khai. Không thể đề xuất lại.`);
      return;
    }
    setLocation(nextLocation);
    setManualAddress('');
    setName(nextLocation.name || '');
    setDescription('');
    setPhoto(null);
    setPreview('');
    setRemovePhoto(false);
    setError('');
  };

  const confirmCoordinates = (event) => {
    event.preventDefault();
    const coordinates = parseCoordinatePair(coordinateText);
    if (!coordinates) {
      setError('Nhập tọa độ thập phân hợp lệ theo thứ tự vĩ độ, kinh độ.');
      return;
    }

    setLocation({
      provider: 'manual',
      lat: coordinates.lat,
      lng: coordinates.lng,
      address: manualAddress,
    });
    setName('');
    setDescription('');
    setPhoto(null);
    setPreview('');
    setRemovePhoto(false);
    setError('');
  };

  const choosePhoto = (event) => {
    const file = event.target.files?.[0] ?? null;
    try {
      validatePhoto(file);
      if (preview) URL.revokeObjectURL(preview);
      setPhoto(file);
      setPreview(file ? URL.createObjectURL(file) : '');
      setRemovePhoto(false);
      setError('');
    } catch (validationError) {
      event.target.value = '';
      setError(validationError.message);
    }
  };

  const submit = async (event) => {
    event.preventDefault();
    if (!location) return;
    setBusy(true);
    setError('');
    try {
      await locationService.submit({
        locationId: location.id ?? null,
        locationSource: location.provider === 'manual' ? 'manual' : 'osm',
        lat: location.lat,
        lng: location.lng,
        address: manualAddress,
        proposedName: name,
        description,
        photo,
        removePhoto,
      });
      navigate('/locations', { state: { activeTab: 'mine' } });
    } catch (submitError) {
      setError(submitError.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="page-shell location-suggestion-page">
      <Link to="/locations" className="back-link"><Icon name="back" size={18} /> Quay lại địa điểm</Link>
      <header className="locations-heading location-suggestion-heading">
        <div>
          <span className="section-eyebrow">ĐỀ XUẤT ĐỊA ĐIỂM</span>
          <h1>Chia sẻ một địa điểm mới</h1>
          <p>Tìm và chọn vị trí, sau đó thêm thông tin ngay tại đây. Nội dung chỉ công khai sau khi admin duyệt.</p>
        </div>
      </header>

      <div className={`location-suggestion-layout ${location ? '' : 'is-picking'}`}>
        <div className="location-suggestion-form">
          {!lockedLocation && (
            <section className="location-picker">
              <div className="location-picker-heading">
                <span className="location-picker-step">1</span>
                <div><h2>Chọn vị trí</h2><p>Tìm trên bản đồ hoặc dán tọa độ của địa điểm chưa có trên bản đồ.</p></div>
              </div>
              <div className="location-input-methods" role="tablist" aria-label="Cách chọn vị trí">
                <button type="button" role="tab" aria-selected={inputMethod === 'osm'} onClick={() => changeInputMethod('osm')}>
                  Tìm trên OSM
                </button>
                <button type="button" role="tab" aria-selected={inputMethod === 'manual'} onClick={() => changeInputMethod('manual')}>
                  Dán tọa độ
                </button>
              </div>
              {inputMethod === 'osm' ? (
                <form className="location-osm-search" onSubmit={searchLocations}>
                  <label htmlFor="osm-location-search">Tên địa điểm hoặc địa chỉ</label>
                  <div>
                    <input id="osm-location-search" value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Ví dụ: Bãi Sau, Vũng Tàu" required />
                    <button type="submit" className="btn btn-primary" disabled={searchBusy || !query.trim()}>
                      {searchBusy ? 'Đang tìm...' : 'Tìm vị trí'}
                    </button>
                  </div>
                  <small className="location-form-hint">Tìm kiếm chỉ chạy khi bạn bấm nút, không tự gửi theo từng ký tự.</small>
                </form>
              ) : null}
              {inputMethod === 'osm' && recentSearches.length > 0 && (
                <div className="recent-location-searches" aria-label="Tên địa điểm đã tìm gần đây">
                  <span>Tìm gần đây:</span>
                  {recentSearches.map((name) => (
                    <button
                      type="button"
                      key={name}
                      onClick={() => {
                        setQuery(name);
                        setSearchBusy(true);
                        setSearchError('');
                        setSearchResults([]);
                        setPublicSearchResults([]);
                        setLocation(null);
                        locationService.searchSuggestion(name)
                          .then((result) => {
                            setSearchResults(result.locations);
                            setPublicSearchResults(result.publicLocations);
                            if (result.locations.length === 0) setSearchError('Không tìm thấy vị trí. Thử tên khu vực hoặc địa chỉ khác.');
                            setRecentSearches(rememberLocationSearch(name));
                          })
                          .catch((searchRequestError) => setSearchError(searchRequestError.message))
                          .finally(() => setSearchBusy(false));
                      }}
                    >
                      {name}
                    </button>
                  ))}
                </div>
              )}
              {inputMethod === 'manual' && (
                <form className="location-coordinate-form" onSubmit={confirmCoordinates}>
                  <label className="field">
                    <span>Tọa độ (vĩ độ, kinh độ) *</span>
                    <input
                      value={coordinateText}
                      onChange={(event) => setCoordinateText(event.target.value)}
                      placeholder="10.762622, 106.660172"
                      inputMode="decimal"
                      required
                    />
                    <small>Dán cặp tọa độ thập phân, theo thứ tự latitude, longitude. Google Maps: nhấn giữ điểm trên bản đồ rồi sao chép tọa độ.</small>
                  </label>
                  <button type="submit" className="btn btn-primary">Xác nhận vị trí</button>
                </form>
              )}
              {error && !location && <p className="location-form-error" role="alert">{error}</p>}
              {searchError && <p className="location-form-error" role="alert">{searchError}</p>}
              {publicSearchResults.length > 0 && (
                <div className="location-public-exists" role="alert">
                  <strong>Địa điểm này đã có trên website</strong>
                  <p>Không cần đề xuất lại. Bạn có thể xem hoặc đánh giá địa điểm công khai:</p>
                  {publicSearchResults.map((publicLocation) => (
                    <Link key={publicLocation.id} className="location-public-exists-link" to={`/locations/${publicLocation.id}`}>
                      <Icon name="pin" size={16} />
                      <span><strong>{publicLocation.name}</strong><small>{publicLocation.address}</small></span>
                      <span>Xem địa điểm</span>
                    </Link>
                  ))}
                </div>
              )}
              {publicSearchResults.length === 0 && searchResults.length > 0 && (
                <div className="location-osm-results" aria-label="Kết quả tìm vị trí">
                  {searchResults.map((result) => (
                    <button
                      type="button"
                      key={result.id || result.provider_place_id}
                      className={`location-osm-result ${location?.id === result.id ? 'is-selected' : ''}`}
                      aria-pressed={location?.id === result.id}
                      onClick={() => selectLocation(result)}
                    >
                      <Icon name="pin" size={18} />
                      <span><strong>{result.name}</strong><small>{result.address}</small></span>
                      <small>{locationTypeLabel(result)}</small>
                    </button>
                  ))}
                </div>
              )}
            </section>
          )}

          {location && (
            <form className="location-suggestion-details" onSubmit={submit}>
              <div className="location-picker-heading">
                <span className="location-picker-step">{lockedLocation ? '✓' : '2'}</span>
                <div><h2>{submission ? 'Cập nhật thông tin' : 'Thông tin địa điểm'}</h2><p>Điền những nội dung sẽ hiển thị sau khi được duyệt.</p></div>
              </div>
              <div className="location-selected-summary">
                <Icon name="pin" size={17} />
                <span>
                  <strong>{location.provider === 'manual' ? 'Tọa độ đã xác nhận' : location.name}</strong>
                  <small>{location.provider === 'manual' ? `${location.lat}, ${location.lng}` : location.address || 'Vị trí OpenStreetMap'}</small>
                </span>
                {!lockedLocation && <button type="button" className="btn btn-ghost btn-sm" onClick={() => { setLocation(null); setSearchResults([]); }}>Đổi vị trí</button>}
              </div>

              {location.provider === 'manual' && (
                <label className="field">
                  <span>Địa chỉ hoặc mô tả vị trí <small>(không bắt buộc)</small></span>
                  <input value={manualAddress} onChange={(event) => setManualAddress(event.target.value)} maxLength="500" placeholder="Ví dụ: Lối vào đường mòn, gần cầu..." />
                  <small>Địa chỉ này do bạn cung cấp; tọa độ đã chọn được giữ nguyên.</small>
                </label>
              )}

              <label className="field">
                <span>Tên địa điểm *</span>
                <input value={name} onChange={(event) => setName(event.target.value)} maxLength="150" required />
                <small>Tên này sẽ hiển thị trong danh bạ sau khi được duyệt.</small>
              </label>

              <label className="field">
                <span>Mô tả địa điểm</span>
                <textarea
                  rows="5"
                  maxLength="2000"
                  value={description}
                  onChange={(event) => setDescription(event.target.value)}
                  placeholder="Chia sẻ điều đặc biệt, trải nghiệm hoặc lưu ý hữu ích cho khách ghé thăm..."
                />
                <small>{description.length}/2.000 ký tự</small>
              </label>

              <div className="field">
                <span>Ảnh đại diện ban đầu <small>(không bắt buộc)</small></span>
                <p className="location-form-hint">Ảnh sẽ ở chế độ riêng tư trong lúc chờ duyệt và chỉ xuất hiện công khai sau khi địa điểm được chấp thuận.</p>
                {preview ? (
                  <div className="location-submission-photo-preview">
                    <img src={preview} alt="Xem trước ảnh đề xuất" />
                    <button type="button" className="btn btn-ghost btn-sm" onClick={() => { setPhoto(null); setPreview(''); setRemovePhoto(Boolean(submission?.has_initial_photo)); }}>
                      Bỏ ảnh mới
                    </button>
                  </div>
                ) : submission?.has_initial_photo && !removePhoto ? (
                  <div className="location-submission-photo-preview">
                    <SubmissionPhoto submissionId={submission.id} className="" alt="Ảnh đang chờ duyệt" />
                    <button type="button" className="btn btn-ghost btn-sm" onClick={() => setRemovePhoto(true)}>Gỡ ảnh cũ</button>
                  </div>
                ) : (
                  <label className="location-submission-upload">
                    <Icon name="image" size={22} />
                    <strong>Chọn ảnh địa điểm</strong>
                    <small>JPG, PNG hoặc WebP · tối đa 5 MB</small>
                    <input type="file" accept={PHOTO_ACCEPT} onChange={choosePhoto} />
                  </label>
                )}
                {removePhoto && (
                  <button type="button" className="btn btn-ghost btn-sm" onClick={() => setRemovePhoto(false)}>Giữ ảnh hiện tại</button>
                )}
                {(photo || (submission?.has_initial_photo && !removePhoto)) && (
                  <label className="location-submission-change-photo">
                    Thay ảnh
                    <input type="file" accept={PHOTO_ACCEPT} onChange={choosePhoto} />
                  </label>
                )}
              </div>

              {submission?.rejection_reason && (
                <div className="location-rejection-reason"><strong>Lý do lần trước:</strong> {submission.rejection_reason}</div>
              )}
              {error && <p className="location-form-error" role="alert">{error}</p>}
              <div className="location-suggestion-actions">
                <Link to="/locations" className="btn btn-ghost">Hủy</Link>
                <button type="submit" className="btn btn-primary" disabled={busy || !name.trim()}>
                  {busy ? 'Đang gửi...' : submission ? 'Gửi lại để duyệt' : 'Gửi admin duyệt'}
                </button>
              </div>
            </form>
          )}
        </div>

        {location && <aside className="location-suggestion-place">
          {location.lat !== null && location.lng !== null ? (
            <iframe
              className="location-suggestion-map"
              title={`Bản đồ vị trí ${location.name}`}
              src={`https://www.openstreetmap.org/export/embed.html?bbox=${encodeURIComponent([Number(location.lng) - 0.006, Number(location.lat) - 0.004, Number(location.lng) + 0.006, Number(location.lat) + 0.004].map((value) => value.toFixed(6)).join(','))}&layer=mapnik&marker=${location.lat},${location.lng}`}
              loading="lazy"
              referrerPolicy="no-referrer-when-downgrade"
            />
          ) : (
            <div className="location-suggestion-map-placeholder"><Icon name="pin" size={28} /><span>Chọn vị trí để xem bản đồ</span></div>
          )}
          <div className="location-suggestion-place-content">
            <span className="location-detail-type">{locationTypeLabel(location)}</span>
            <h2>{location.provider === 'manual' ? 'Vị trí do bạn cung cấp' : location.name}</h2>
            <p>{location.provider === 'manual' ? (manualAddress || 'Bạn có thể bổ sung địa chỉ hoặc mô tả vị trí.') : location.address || 'Chưa có địa chỉ từ OpenStreetMap'}</p>
            {location.lat !== null && location.lng !== null && <dl>
              <div><dt>Tọa độ</dt><dd>{location.lat}, {location.lng}</dd></div>
              <div><dt>Nguồn vị trí</dt><dd>{location.provider === 'manual' ? 'Người gửi cung cấp' : 'OpenStreetMap'}</dd></div>
            </dl>}
            {location.lat !== null && location.lng !== null && <a href={`https://www.openstreetmap.org/?mlat=${location.lat}&mlon=${location.lng}#map=16/${location.lat}/${location.lng}`} target="_blank" rel="noreferrer">
              Xem vị trí trên bản đồ
            </a>}
          </div>
        </aside>}
      </div>
    </div>
  );
}
