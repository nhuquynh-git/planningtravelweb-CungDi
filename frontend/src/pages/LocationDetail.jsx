import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { EmptyState, LoadingStatus, Modal } from '../components';
import UserAvatar from '../components/UserAvatar';
import AchievementStars from '../components/AchievementStars';
import Icon from '../components/Icons';
import { useAuth } from '../contexts/AuthContext';
import { locationService } from '../services/locationService';
import { adminLocationService } from '../services/adminLocationService';
import { PHOTO_ACCEPT, validatePhoto } from '../utils/photo';
import { formatRating, locationImageUrl, locationTypeLabel } from './locationUtils';
import './Locations.css';

const REASONS = [
  ['spam', 'Spam'],
  ['offensive', 'Nội dung xúc phạm'],
  ['inappropriate_photo', 'Ảnh không phù hợp'],
  ['other', 'Lý do khác'],
];

export default function LocationDetail() {
  const { id } = useParams();
  const { user, isAuthenticated } = useAuth();
  const [location, setLocation] = useState(null);
  const [reviews, setReviews] = useState({ reviews: [], pagination: { pages: 0, total: 0 } });
  const [myReview, setMyReview] = useState(null);
  const [ratingFilter, setRatingFilter] = useState(0);
  const [sort, setSort] = useState('newest');
  const [page, setPage] = useState(1);
  const [refreshKey, setRefreshKey] = useState(0);
  const [loadedRequest, setLoadedRequest] = useState('');
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [reporting, setReporting] = useState(null);
  const [reportReason, setReportReason] = useState('inappropriate_photo');
  const [reportDescription, setReportDescription] = useState('');
  const [reportBusy, setReportBusy] = useState(false);
  const [reportError, setReportError] = useState('');
  const [coverBusy, setCoverBusy] = useState(null);
  const [editingCover, setEditingCover] = useState(false);
  const [coverUploadPhoto, setCoverUploadPhoto] = useState(null);
  const [coverUploadBusy, setCoverUploadBusy] = useState(false);
  const [coverUploadError, setCoverUploadError] = useState('');
  const [editingLocation, setEditingLocation] = useState(false);
  const [editForm, setEditForm] = useState({ name: '', address: '', description: '' });
  const [editBusy, setEditBusy] = useState(false);
  const [editError, setEditError] = useState('');
  const isAdmin = user?.groups?.some((group) => ['admin', 'superadmin'].includes(group));
  const requestKey = JSON.stringify([id, isAuthenticated, refreshKey]);
  const loading = loadedRequest !== requestKey;

  useEffect(() => {
    let active = true;
    Promise.all([
      locationService.detail(id),
      isAuthenticated ? locationService.myReview(id) : Promise.resolve(null),
    ]).then(([place, ownReview]) => {
      if (!active) return;
      setLocation(place);
      setMyReview(ownReview);
      setError('');
      setLoadedRequest(requestKey);
    }).catch((err) => {
      if (active) {
        setError(err.message);
        setLoadedRequest(requestKey);
      }
    });
    return () => { active = false; };
  }, [id, isAuthenticated, refreshKey, requestKey]);

  useEffect(() => {
    let active = true;
    locationService.reviews(id, { rating: ratingFilter || '', sort, page })
      .then((data) => { if (active) setReviews(data); })
      .catch((err) => { if (active) setError(err.message); });
    return () => { active = false; };
  }, [id, ratingFilter, sort, page, refreshKey]);

  const refresh = () => {
    setNotice('');
    setRefreshKey((value) => value + 1);
  };

  const submitReport = async (event) => {
    event.preventDefault();
    setReportBusy(true);
    setReportError('');
    try {
      await locationService.reportReview(reporting.id, reportReason, reportDescription.trim());
      setReporting(null);
      setReportDescription('');
      setNotice('Đã gửi báo cáo để admin xem xét.');
    } catch (err) {
      setReportError(err.message);
    } finally {
      setReportBusy(false);
    }
  };

  const chooseCover = async (reviewId) => {
    setCoverBusy(reviewId);
    setError('');
    try {
      await adminLocationService.chooseCover(id, reviewId);
      refresh();
    } catch (err) {
      setError(err.message);
    } finally {
      setCoverBusy(null);
    }
  };

  const openCoverEditor = () => {
    setCoverUploadPhoto(null);
    setCoverUploadError('');
    setEditingCover(true);
  };

  const chooseCoverPhoto = (event) => {
    const file = event.target.files?.[0] ?? null;
    try {
      validatePhoto(file);
      setCoverUploadPhoto(file);
      setCoverUploadError('');
    } catch (err) {
      event.target.value = '';
      setCoverUploadPhoto(null);
      setCoverUploadError(err.message);
    }
  };

  const saveCoverPhoto = async (event) => {
    event.preventDefault();
    if (!coverUploadPhoto) {
      setCoverUploadError('Vui lòng chọn ảnh mới.');
      return;
    }
    setCoverUploadBusy(true);
    setCoverUploadError('');
    try {
      const result = await adminLocationService.uploadCover(id, coverUploadPhoto);
      setLocation((current) => current
        ? { ...current, cover_photo_url: result.cover_url, cover_review_id: null }
        : current);
      setEditingCover(false);
      setCoverUploadPhoto(null);
      setNotice('Đã cập nhật ảnh bìa địa điểm.');
    } catch (err) {
      setCoverUploadError(err.message);
    } finally {
      setCoverUploadBusy(false);
    }
  };

  const openLocationEditor = () => {
    setEditForm({
      name: location.name || '',
      address: location.address || '',
      description: location.description || '',
    });
    setEditError('');
    setEditingLocation(true);
  };

  const saveLocation = async (event) => {
    event.preventDefault();
    setEditBusy(true);
    setEditError('');
    try {
      await adminLocationService.updateLocation(id, editForm);
      setEditingLocation(false);
      setNotice('Đã cập nhật địa điểm công khai.');
      refresh();
    } catch (err) {
      setEditError(err.message);
    } finally {
      setEditBusy(false);
    }
  };

  if (loading) return <div className="page-shell"><LoadingStatus label="Đang tải địa điểm..." /></div>;
  if (error && !location) return <div className="page-shell"><div className="inline-error" role="alert">{error}</div><Link className="back-link" to="/locations">Quay lại danh sách</Link></div>;
  if (!location) return null;

  const coverPhoto = locationImageUrl(location.cover_photo_url);
  const hasCoordinates = location.lat !== null && location.lng !== null;
  const latitude = Number(location.lat);
  const longitude = Number(location.lng);
  const bounds = [longitude - 0.006, latitude - 0.004, longitude + 0.006, latitude + 0.004]
    .map((value) => value.toFixed(6)).join(',');
  const mapEmbedUrl = `https://www.openstreetmap.org/export/embed.html?bbox=${encodeURIComponent(bounds)}&layer=mapnik&marker=${latitude},${longitude}`;
  const mapUrl = hasCoordinates
    ? `https://www.openstreetmap.org/?mlat=${location.lat}&mlon=${location.lng}#map=16/${location.lat}/${location.lng}`
    : `https://www.openstreetmap.org/search?query=${encodeURIComponent(location.name)}`;

  return (
    <div className="page-shell location-detail-page">
      <Link to="/locations" className="back-link"><Icon name="back" size={18} /> Tất cả địa điểm</Link>
      {error && <div className="inline-error" role="alert">{error}</div>}
      {notice && <div className="inline-success" role="status">{notice}</div>}

      <section className="location-detail-hero">
        <div className={`location-detail-cover ${coverPhoto ? '' : 'has-fallback'}`}>
          {coverPhoto ? <img src={coverPhoto} alt={`Ảnh bìa ${location.name}`} /> : (
            <div><Icon name="pin" size={42} /><span>Chưa có ảnh bìa</span></div>
          )}
          <span className="location-cover-label"><Icon name="image" size={15} /> Ảnh bìa địa điểm</span>
          {isAdmin && (
            <button type="button" className="btn btn-primary btn-sm location-cover-admin-edit" onClick={openCoverEditor}>
              <Icon name="edit" size={15} /> Thay ảnh
            </button>
          )}
        </div>
        <div className="location-detail-heading">
          <span className="location-detail-type">{locationTypeLabel(location)}</span>
          <div className="location-detail-title-row">
            <h1>{location.name}</h1>
            {isAdmin && (
              <button type="button" className="btn btn-ghost btn-sm" onClick={openLocationEditor}>
                <Icon name="edit" size={16} /> Chỉnh sửa địa điểm
              </button>
            )}
          </div>
          <p><Icon name="pin" size={16} /> {location.address || 'Chưa có địa chỉ'}</p>
          {location.description && <p className="location-detail-description">{location.description}</p>}
          <div className="location-detail-rating">
            <strong>★ {formatRating(location.rating_avg)}</strong>
            <span>{location.rating_count} đánh giá</span>
          </div>
          {location.contributor && (
            <div className="location-contributor">
              <UserAvatar className="location-contributor-avatar" name={location.contributor.name} src={location.contributor.avatar_url} />
              <span><small>Đóng góp bởi</small><strong>{location.contributor.name}</strong></span>
              <AchievementStars stars={location.contributor.achievement_stars} />
            </div>
          )}
          <dl className="location-detail-facts">
            <div><dt>Địa chỉ</dt><dd>{location.address || 'Chưa có địa chỉ'}</dd></div>
            <div><dt>Tọa độ</dt><dd>{location.lat}, {location.lng}</dd></div>
            <div><dt>Nguồn vị trí</dt><dd>{location.provider === 'manual' ? 'Người gửi cung cấp' : 'OpenStreetMap'}</dd></div>
          </dl>
        </div>
      </section>

      {location.review_photos.length > 0 && (
        <section className="location-photo-gallery" aria-label="Ảnh do người dùng đánh giá gửi">
          {location.review_photos.map((photo) => (
            <figure key={photo.id}>
              <img src={locationImageUrl(photo.photo_url)} alt={`Ảnh đánh giá ${photo.rating} sao`} loading="lazy" />
              {isAdmin && (
                <button type="button" className="location-cover-select" disabled={coverBusy === photo.id || location.cover_review_id === photo.id} onClick={() => chooseCover(photo.id)}>
                  {location.cover_review_id === photo.id ? 'Ảnh bìa hiện tại' : coverBusy === photo.id ? 'Đang chọn...' : 'Chọn ảnh bìa'}
                </button>
              )}
            </figure>
          ))}
        </section>
      )}

      <section className="location-map-section">
        <div className="location-section-heading"><div><span className="section-eyebrow">VỊ TRÍ</span><h2>Tìm đường đến đây</h2></div></div>
        {hasCoordinates && (
          <iframe
            title={`Bản đồ vị trí ${location.name}`}
            src={mapEmbedUrl}
            loading="lazy"
            referrerPolicy="no-referrer-when-downgrade"
          />
        )}
        <a className="btn btn-ghost" href={mapUrl} target="_blank" rel="noreferrer">
          <Icon name="pin" size={16} /> Mở trên OpenStreetMap
        </a>
      </section>

      {location.affiliate_links.length > 0 && (
        <section className="location-affiliates">
          <div className="location-section-heading"><div><span className="section-eyebrow">GỢI Ý HỮU ÍCH</span><h2>Dịch vụ gần địa điểm</h2></div></div>
          <div className="location-affiliate-grid">
            {location.affiliate_links.map((item) => (
              <a key={item.id} href={item.url} target="_blank" rel="noreferrer" className="location-affiliate-card">
                {item.image_url && <img src={locationImageUrl(item.image_url)} alt="" loading="lazy" />}
                <span><strong>{item.title}</strong><small>{item.provider} · {item.link_type}</small></span>
                <Icon name="up" size={15} />
              </a>
            ))}
          </div>
        </section>
      )}

      <section className="location-reviews-section">
        <div className="location-section-heading">
          <div><span className="section-eyebrow">ĐÁNH GIÁ CỘNG ĐỒNG</span><h2>Chia sẻ trải nghiệm</h2></div>
        </div>
        <RatingSummary location={location} />
        <ReviewForm key={`${id}:${myReview?.id ?? 'new'}:${myReview?.updated_at ?? ''}`} locationId={id} review={myReview} onSaved={refresh} isAuthenticated={isAuthenticated} />

        <div className="location-review-toolbar">
          <div className="location-rating-filters" aria-label="Lọc đánh giá theo số sao">
            {[0, 5, 4, 3, 2, 1].map((rating) => (
              <button key={rating} type="button" aria-pressed={ratingFilter === rating} className={ratingFilter === rating ? 'is-active' : ''} onClick={() => { setRatingFilter(rating); setPage(1); }}>
                {rating === 0 ? 'Tất cả' : `${rating} sao`}
              </button>
            ))}
          </div>
          <label className="locations-sort">
            <span>Sắp xếp</span>
            <select value={sort} onChange={(event) => { setSort(event.target.value); setPage(1); }}>
              <option value="newest">Mới nhất</option>
              <option value="highest">Điểm cao</option>
            </select>
          </label>
        </div>

        {reviews.reviews.length === 0 ? (
          <EmptyState title="Chưa có đánh giá phù hợp" message="Hãy là người đầu tiên chia sẻ trải nghiệm tại đây." />
        ) : (
          <div className="location-review-list">
            {reviews.reviews.map((review) => (
              <article className="location-review-card" key={review.id}>
                <UserAvatar className="location-review-avatar" name={review.reviewer_name} src={review.reviewer_avatar} />
                <div className="location-review-main">
                  <div className="location-review-meta">
                    <strong>{review.reviewer_name}</strong>
                    <AchievementStars stars={review.reviewer_achievement_stars} />
                    <span>{new Date(review.created_at).toLocaleDateString('vi-VN')}</span>
                  </div>
                  <div className="location-review-stars" aria-label={`${review.rating} trên 5 sao`}>{'★'.repeat(Number(review.rating))}{'☆'.repeat(5 - Number(review.rating))}</div>
                  {review.comment && <p>{review.comment}</p>}
                  {review.photo_url && (
                    <>
                      <img className="location-review-photo" src={locationImageUrl(review.photo_url)} alt={`Ảnh trong đánh giá của ${review.reviewer_name}`} loading="lazy" />
                      {isAdmin && (
                        <button
                          type="button"
                          className="location-review-cover-select"
                          disabled={coverBusy === review.id || Number(location.cover_review_id) === Number(review.id)}
                          onClick={() => chooseCover(review.id)}
                        >
                          {Number(location.cover_review_id) === Number(review.id) ? 'Ảnh bìa hiện tại' : coverBusy === review.id ? 'Đang chọn...' : 'Chọn ảnh bìa'}
                        </button>
                      )}
                    </>
                  )}
                </div>
                {isAuthenticated && Number(user?.id) !== Number(review.user_id) && (
                  <button type="button" className="location-report-button" onClick={() => { setReporting(review); setReportError(''); }}>
                    Báo cáo
                  </button>
                )}
              </article>
            ))}
          </div>
        )}
        {reviews.pagination.pages > 1 && (
          <nav className="locations-pagination" aria-label="Phân trang đánh giá">
            <button type="button" className="btn btn-ghost" disabled={page <= 1} onClick={() => setPage((value) => value - 1)}>Trước</button>
            <span>Trang {page} / {reviews.pagination.pages}</span>
            <button type="button" className="btn btn-ghost" disabled={page >= reviews.pagination.pages} onClick={() => setPage((value) => value + 1)}>Xem thêm</button>
          </nav>
        )}
      </section>

      {editingLocation && (
        <Modal title="Chỉnh sửa địa điểm công khai" onClose={() => setEditingLocation(false)} wide>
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
              <button type="button" className="btn btn-ghost" onClick={() => setEditingLocation(false)}>Hủy</button>
              <button type="submit" className="btn btn-primary" disabled={editBusy}>{editBusy ? 'Đang lưu...' : 'Lưu thay đổi'}</button>
            </div>
          </form>
        </Modal>
      )}

      {editingCover && (
        <Modal title={`Thay ảnh bìa: ${location.name}`} onClose={() => { setEditingCover(false); setCoverUploadPhoto(null); }}>
          <form onSubmit={saveCoverPhoto}>
            {coverUploadPhoto && <p className="page-hint">Ảnh đã chọn: {coverUploadPhoto.name}</p>}
            <label className="field"><span>Chọn ảnh từ máy</span>
              <input type="file" accept={PHOTO_ACCEPT} onChange={chooseCoverPhoto} />
              <small>JPG, PNG hoặc WebP · tối đa 5 MB</small>
            </label>
            {coverUploadError && <p className="location-form-error" role="alert">{coverUploadError}</p>}
            <div className="modal-actions">
              <button type="button" className="btn btn-ghost" onClick={() => { setEditingCover(false); setCoverUploadPhoto(null); }}>Hủy</button>
              <button type="submit" className="btn btn-primary" disabled={coverUploadBusy}>{coverUploadBusy ? 'Đang tải ảnh...' : 'Lưu ảnh mới'}</button>
            </div>
          </form>
        </Modal>
      )}

      {reporting && (
        <Modal title="Báo cáo đánh giá" onClose={() => setReporting(null)}>
          <form onSubmit={submitReport}>
            <label className="field"><span>Lý do báo cáo</span>
              <select value={reportReason} onChange={(event) => setReportReason(event.target.value)}>
                {REASONS.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
              </select>
            </label>
            <label className="field"><span>Mô tả thêm (không bắt buộc)</span><textarea rows="3" maxLength="1000" value={reportDescription} onChange={(event) => setReportDescription(event.target.value)} /></label>
            {reportError && <p className="location-form-error" role="alert">{reportError}</p>}
            <div className="modal-actions">
              <button type="button" className="btn btn-ghost" onClick={() => setReporting(null)}>Hủy</button>
              <button type="submit" className="btn btn-primary" disabled={reportBusy}>{reportBusy ? 'Đang gửi...' : 'Gửi báo cáo'}</button>
            </div>
          </form>
        </Modal>
      )}
    </div>
  );
}

function RatingSummary({ location }) {
  const total = Number(location.rating_count) || 0;
  return (
    <div className="location-rating-summary">
      <div className="location-rating-score">
        <strong>{formatRating(location.rating_avg)}</strong>
        <span className="location-review-stars" aria-hidden="true">★★★★★</span>
        <small>{total} đánh giá</small>
      </div>
      <div className="location-rating-bars">
        {location.rating_distribution.map(({ rating, count }) => (
          <div key={rating} className="location-rating-bar">
            <span>{rating} sao</span>
            <div><span style={{ width: `${total ? (count / total) * 100 : 0}%` }} /></div>
            <small>{count}</small>
          </div>
        ))}
      </div>
    </div>
  );
}

function ReviewForm({ locationId, review, onSaved, isAuthenticated }) {
  const [rating, setRating] = useState(Number(review?.rating) || 5);
  const [comment, setComment] = useState(review?.comment || '');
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
    } catch (err) {
      event.target.value = '';
      setError(err.message);
    }
  };

  const save = async (event) => {
    event.preventDefault();
    setBusy(true);
    setError('');
    try {
      await locationService.saveReview(locationId, { rating, comment, photo, removePhoto });
      onSaved();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  if (!isAuthenticated) {
    return <div className="location-review-signin"><Icon name="lock" size={18} /> <span>Đăng nhập để chia sẻ đánh giá và ảnh của bạn.</span> <Link to="/login">Đăng nhập</Link></div>;
  }

  return (
    <form className="location-review-form" onSubmit={save}>
      <strong>{review ? 'Cập nhật đánh giá của bạn' : 'Viết đánh giá của bạn'}</strong>
      {review?.status === 'hidden' && <p className="location-form-error">Đánh giá của bạn đang bị ẩn để admin xem xét. Cập nhật nội dung không tự công khai lại.</p>}
      {review?.status === 'pending' && <p className="inline-success" role="status">Đánh giá có ảnh đang chờ admin duyệt. Nội dung và ảnh chưa xuất hiện công khai.</p>}
      {review?.status === 'rejected' && (
        <p className="location-form-error" role="status">
          Đánh giá có ảnh bị từ chối{review.rejection_reason ? `: ${review.rejection_reason}` : '.'} Chỉnh nội dung rồi gửi lại để admin xem xét.
        </p>
      )}
      <div className="location-star-picker" role="group" aria-label="Chọn số sao">
        {[1, 2, 3, 4, 5].map((value) => (
          <button type="button" key={value} aria-label={`${value} sao`} aria-pressed={rating === value} onClick={() => setRating(value)}>
            {value <= rating ? '★' : '☆'}
          </button>
        ))}
      </div>
      <label className="sr-only" htmlFor="location-review-comment">Nội dung đánh giá</label>
      <textarea id="location-review-comment" rows="3" maxLength="2000" value={comment} onChange={(event) => setComment(event.target.value)} placeholder="Chia sẻ trải nghiệm của bạn về địa điểm này..." />
      {Number(review?.has_pending_photo) === 1 && (
        <div className="location-review-pending-photo">
          <span>Ảnh đang chờ duyệt, hiện chỉ bạn và admin xem được.</span>
          <button type="button" className="btn btn-ghost btn-sm" onClick={() => setRemovePhoto(true)}>Gỡ ảnh chờ duyệt</button>
        </div>
      )}
      {review?.photo_url && !removePhoto && !preview && (
        <div className="location-review-current-photo">
          <img src={locationImageUrl(review.photo_url)} alt="Ảnh hiện tại trong đánh giá của bạn" />
          <button type="button" className="btn btn-ghost btn-sm" onClick={() => setRemovePhoto(true)}>Gỡ ảnh</button>
        </div>
      )}
      <div className="location-review-form-footer">
        <label className="location-upload-button">
          <Icon name="image" size={17} /> {(review?.photo_url || Number(review?.has_pending_photo) === 1) && !removePhoto ? 'Đổi ảnh' : 'Thêm ảnh'}
          <input type="file" accept={PHOTO_ACCEPT} onChange={choosePhoto} />
        </label>
        <small>Tối đa 1 ảnh, JPG/PNG/WebP, 5 MB</small>
        {preview && <img className="location-review-preview" src={preview} alt="Xem trước ảnh đánh giá" />}
        {removePhoto && <button type="button" className="btn btn-ghost btn-sm" onClick={() => setRemovePhoto(false)}>Giữ ảnh</button>}
        <button type="submit" className="btn btn-primary" disabled={busy}>
          {busy ? 'Đang lưu...' : review?.status === 'rejected' ? 'Gửi lại để duyệt' : review ? 'Cập nhật đánh giá' : 'Gửi đánh giá'}
        </button>
      </div>
      {error && <p className="location-form-error" role="alert">{error}</p>}
    </form>
  );
}
