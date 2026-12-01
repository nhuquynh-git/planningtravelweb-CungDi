import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { LoadingStatus } from '../components';
import SubmissionPhoto from '../components/SubmissionPhoto';
import Icon from '../components/Icons';
import { locationService } from '../services/locationService';
import { PHOTO_ACCEPT, validatePhoto } from '../utils/photo';
import { locationTypeLabel } from './locationUtils';
import './Locations.css';

export default function LocationSuggestion() {
  const { locationId } = useParams();
  const [context, setContext] = useState(null);
  const [loadedId, setLoadedId] = useState('');
  const [error, setError] = useState('');

  useEffect(() => {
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

  if (loadedId !== locationId) return <div className="page-shell"><LoadingStatus label="Đang tải vị trí..." /></div>;
  if (error || !context) {
    return (
      <div className="page-shell">
        <div className="inline-error" role="alert">{error || 'Không thể tải thông tin vị trí.'}</div>
        <Link className="back-link" to="/locations">Quay lại danh sách địa điểm</Link>
      </div>
    );
  }

  return <SuggestionForm key={locationId} context={context} />;
}

function SuggestionForm({ context }) {
  const navigate = useNavigate();
  const { location, submission } = context;
  const latitude = Number(location.lat);
  const longitude = Number(location.lng);
  const hasCoordinates = location.lat !== null && location.lng !== null
    && Number.isFinite(latitude) && Number.isFinite(longitude);
  const bounds = [longitude - 0.006, latitude - 0.004, longitude + 0.006, latitude + 0.004]
    .map((value) => value.toFixed(6)).join(',');
  const mapEmbedUrl = `https://www.openstreetmap.org/export/embed.html?bbox=${encodeURIComponent(bounds)}&layer=mapnik&marker=${latitude},${longitude}`;
  const [name, setName] = useState(submission?.proposed_name || location.name || '');
  const [description, setDescription] = useState(submission?.description || '');
  const [photo, setPhoto] = useState(null);
  const [preview, setPreview] = useState('');
  const [removePhoto, setRemovePhoto] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => () => { if (preview) URL.revokeObjectURL(preview); }, [preview]);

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
    setBusy(true);
    setError('');
    try {
      await locationService.submit({
        locationId: location.id,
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
          <span className="section-eyebrow">ĐỀ XUẤT ĐỊA ĐIỂM · BƯỚC 2/2</span>
          <h1>Hoàn thiện thông tin địa điểm</h1>
          <p>Vị trí được xác thực từ OpenStreetMap. Tên, mô tả và ảnh sẽ được công khai sau khi admin duyệt.</p>
        </div>
      </header>

      <div className="location-suggestion-layout">
        <form className="location-suggestion-form" onSubmit={submit}>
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

        <aside className="location-suggestion-place">
          {hasCoordinates ? (
            <iframe
              className="location-suggestion-map"
              title={`Bản đồ vị trí ${location.name}`}
              src={mapEmbedUrl}
              loading="lazy"
              referrerPolicy="no-referrer-when-downgrade"
            />
          ) : (
            <div className="location-suggestion-map-placeholder"><Icon name="pin" size={28} /><span>Vị trí đã chọn</span></div>
          )}
          <div className="location-suggestion-place-content">
            <span className="location-detail-type">{locationTypeLabel(location)}</span>
            <h2>{location.name}</h2>
            <p>{location.address || 'Chưa có địa chỉ từ OpenStreetMap'}</p>
            <dl>
              <div><dt>Tọa độ</dt><dd>{location.lat}, {location.lng}</dd></div>
              <div><dt>Nguồn dữ liệu</dt><dd>OpenStreetMap</dd></div>
            </dl>
            <a href={`https://www.openstreetmap.org/?mlat=${location.lat}&mlon=${location.lng}#map=16/${location.lat}/${location.lng}`} target="_blank" rel="noreferrer">
              Xem vị trí trên bản đồ
            </a>
          </div>
        </aside>
      </div>
    </div>
  );
}
