import { useCallback, useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { EmptyState, LoadingStatus, Modal } from '../components';
import SubmissionPhoto from '../components/SubmissionPhoto';
import Icon from '../components/Icons';
import { adminLocationService } from '../services/adminLocationService';
import { locationImageUrl, locationTypeLabel } from './locationUtils';
import { PHOTO_ACCEPT, validatePhoto } from '../utils/photo';
import './Locations.css';

const notifyAdminQueuesChanged = () => window.dispatchEvent(new Event('admin-queues:changed'));

export default function AdminLocations() {
  const [searchParams, setSearchParams] = useSearchParams();
  const requestedTab = searchParams.get('tab');
  const [activeTab, setActiveTab] = useState('submissions');
  const [submissions, setSubmissions] = useState([]);
  const [reviews, setReviews] = useState([]);
  const [reports, setReports] = useState([]);
  const [loaded, setLoaded] = useState(false);
  const [busy, setBusy] = useState('');
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [rejecting, setRejecting] = useState(null);
  const [reason, setReason] = useState('');
  const [editing, setEditing] = useState(null);
  const [editForm, setEditForm] = useState({ proposed_name: '', proposed_address: '', description: '' });
  const [photo, setPhoto] = useState(null);
  const loading = !loaded;

  const load = useCallback(async () => {
    try {
      const [submissionData, reviewData, reportData] = await Promise.all([
        adminLocationService.submissions(),
        adminLocationService.pendingReviews(),
        adminLocationService.reports(),
      ]);
      setSubmissions(submissionData.submissions ?? []);
      setReviews(reviewData.reviews ?? []);
      setReports(reportData.reports ?? []);
    } catch (err) {
      setError(err.message);
    } finally {
      setLoaded(true);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  useEffect(() => {
    if (['submissions', 'reviews', 'reports'].includes(requestedTab)) setActiveTab(requestedTab);
  }, [requestedTab]);

  const changeTab = (tab) => {
    setActiveTab(tab);
    setSearchParams({ tab }, { replace: true });
  };

  const openEditor = (item) => {
    setEditing(item);
    setEditForm({
      proposed_name: item.proposed_name || '',
      proposed_address: item.address || '',
      description: item.description || '',
    });
    setPhoto(null);
  };

  const approve = async (event) => {
    event.preventDefault();
    if (!editing) return;
    setBusy(`approve-${editing.submission_id}`);
    setError('');
    setNotice('');
    try {
      await adminLocationService.approve(editing.submission_id, editForm, photo);
      setNotice('Địa điểm đã được cập nhật và công khai.');
      setEditing(null);
      setPhoto(null);
      notifyAdminQueuesChanged();
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  const reject = async (event) => {
    event.preventDefault();
    if (!rejecting) return;
    const { kind, item } = rejecting;
    const id = kind === 'submission' ? item.submission_id : item.review_id;
    setBusy(`reject-${id}`);
    setError('');
    setNotice('');
    try {
      if (kind === 'submission') {
        await adminLocationService.reject(id, reason.trim());
      } else {
        await adminLocationService.rejectReview(id, reason.trim());
      }
      setNotice(kind === 'submission' ? 'Đã từ chối đề xuất địa điểm.' : 'Đã từ chối đánh giá có ảnh.');
      setRejecting(null);
      setReason('');
      notifyAdminQueuesChanged();
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  const moderateReview = async (item) => {
    setBusy(`approve-${item.review_id}`);
    setError('');
    setNotice('');
    try {
      await adminLocationService.approveReview(item.review_id);
      setNotice('Đã duyệt đánh giá và công khai ảnh.');
      notifyAdminQueuesChanged();
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  const choosePhoto = (event) => {
    const file = event.target.files?.[0] ?? null;
    try {
      validatePhoto(file);
      setPhoto(file);
      setError('');
    } catch (err) {
      event.target.value = '';
      setError(err.message);
    }
  };

  const resolveReport = async (reportId, action) => {
    setBusy(`${action}-${reportId}`);
    setError('');
    setNotice('');
    try {
      await adminLocationService.resolveReport(reportId, action);
      setNotice(action === 'hide' ? 'Đã ẩn đánh giá.' : 'Đã bỏ qua báo cáo.');
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  const bulkApproveSubmissions = async () => {
    if (!submissions.length || !window.confirm(`Duyệt tất cả ${submissions.length} đề xuất địa điểm đang chờ?`)) return;
    setBusy('bulk-submissions');
    setError('');
    setNotice('');
    try {
      await adminLocationService.bulkApproveSubmissions(submissions.map((item) => item.submission_id));
      setNotice(`Đã duyệt tất cả ${submissions.length} đề xuất địa điểm.`);
      notifyAdminQueuesChanged();
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  const bulkApproveReviews = async () => {
    if (!reviews.length || !window.confirm(`Duyệt tất cả ${reviews.length} đánh giá có ảnh đang chờ?`)) return;
    setBusy('bulk-reviews');
    setError('');
    setNotice('');
    try {
      await adminLocationService.bulkApproveReviews(reviews.map((item) => item.review_id));
      setNotice(`Đã duyệt tất cả ${reviews.length} đánh giá có ảnh.`);
      notifyAdminQueuesChanged();
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  const bulkDismissReports = async () => {
    if (!reports.length || !window.confirm(`Bỏ qua tất cả ${reports.length} báo cáo đánh giá đang chờ?`)) return;
    setBusy('bulk-reports');
    setError('');
    setNotice('');
    try {
      await adminLocationService.bulkResolveReports(reports.map((item) => item.report_id), 'dismiss');
      setNotice(`Đã bỏ qua tất cả ${reports.length} báo cáo đánh giá.`);
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  return (
    <div className="page-shell admin-locations-page">
      <header className="locations-heading">
        <div>
          <span className="section-eyebrow">QUẢN TRỊ CỘNG ĐỒNG</span>
          <h1>Duyệt địa điểm {submissions.length + reviews.length > 0 && <span className="admin-queue-badge" role="status" aria-atomic="true" aria-label={`${submissions.length + reviews.length} mục chờ duyệt`}>{submissions.length + reviews.length > 99 ? '99+' : submissions.length + reviews.length}</span>}</h1>
          <p>Đề xuất mới chỉ xuất hiện công khai sau khi được duyệt.</p>
        </div>
        <Link className="btn btn-ghost" to="/locations">Xem danh bạ</Link>
      </header>

      <div className="locations-tabs admin-location-tabs" role="tablist" aria-label="Hàng đợi kiểm duyệt">
        <button type="button" role="tab" aria-selected={activeTab === 'submissions'} onClick={() => changeTab('submissions')}>
          Đề xuất địa điểm {submissions.length > 0 && <span role="status" aria-label={`${submissions.length} đề xuất chờ duyệt`}>{submissions.length > 99 ? '99+' : submissions.length}</span>}
        </button>
        <button type="button" role="tab" aria-selected={activeTab === 'reviews'} onClick={() => changeTab('reviews')}>
          Đánh giá có ảnh {reviews.length > 0 && <span role="status" aria-label={`${reviews.length} ảnh đánh giá chờ duyệt`}>{reviews.length > 99 ? '99+' : reviews.length}</span>}
        </button>
        <button type="button" role="tab" aria-selected={activeTab === 'reports'} onClick={() => changeTab('reports')}>
          Báo cáo đánh giá {reports.length > 0 && <span role="status" aria-label={`${reports.length} báo cáo đánh giá chờ xử lý`}>{reports.length > 99 ? '99+' : reports.length}</span>}
        </button>
      </div>

      {error && <div className="inline-error" role="alert">{error}</div>}
      {notice && <div className="inline-success" role="status">{notice}</div>}
      {loading ? <LoadingStatus label="Đang tải hàng đợi..." /> : activeTab === 'submissions' ? (
        submissions.length === 0 ? <EmptyState title="Không có đề xuất chờ duyệt" message="Đề xuất mới sẽ xuất hiện tại đây." /> : (
          <>
            <div className="admin-location-bulk-actions">
              <button type="button" className="btn btn-primary" disabled={busy !== ''} onClick={bulkApproveSubmissions}>
                <Icon name="check" size={16} /> Duyệt tất cả
              </button>
            </div>
            <div className="admin-location-list">
            {submissions.map((item) => (
              <article key={item.submission_id} className="admin-location-card">
                <div className="admin-location-icon"><Icon name="pin" size={22} /></div>
                <div className="admin-location-content">
                  <span className="location-detail-type">{locationTypeLabel(item)}</span>
                  <h2>{item.proposed_name}</h2>
                  {item.description && <p>{item.description}</p>}
                  {item.provider === 'osm' && <small>Tên trên OpenStreetMap: {item.osm_name}</small>}
                  {item.provider === 'manual' && <small>Vị trí và địa chỉ do người gửi cung cấp</small>}
                  <p>{item.address || 'Chưa có địa chỉ'}</p>
                  <small>Đề xuất bởi {item.submitter_name || 'Người dùng'} · {new Date(item.submitted_at).toLocaleDateString('vi-VN')}</small>
                  {item.lat !== null && item.lng !== null && (
                    <a href={`https://www.openstreetmap.org/?mlat=${item.lat}&mlon=${item.lng}#map=16/${item.lat}/${item.lng}`} target="_blank" rel="noreferrer">Xem trên OpenStreetMap</a>
                  )}
                </div>
                {item.has_initial_photo && (
                  <SubmissionPhoto submissionId={item.submission_id} className="admin-submission-photo" alt={`Ảnh được đề xuất cho ${item.proposed_name}`} />
                )}
                <div className="admin-location-actions">
                  <button type="button" className="btn btn-primary" disabled={busy !== ''} onClick={() => openEditor(item)}>
                    <Icon name="edit" size={16} /> Chi tiết &amp; chỉnh sửa
                  </button>
                  <button type="button" className="btn btn-danger-ghost" disabled={busy !== ''} onClick={() => { setRejecting({ kind: 'submission', item }); setReason(''); }}>
                    Từ chối
                  </button>
                </div>
              </article>
            ))}
            </div>
          </>
        )
      ) : activeTab === 'reviews' ? (
        reviews.length === 0 ? <EmptyState title="Không có đánh giá có ảnh chờ duyệt" message="Đánh giá kèm ảnh sẽ xuất hiện tại đây trước khi được công khai." /> : (
          <>
            <div className="admin-location-bulk-actions">
              <button type="button" className="btn btn-primary" disabled={busy !== ''} onClick={bulkApproveReviews}>
                <Icon name="check" size={16} /> Duyệt tất cả
              </button>
            </div>
            <div className="admin-location-list">
            {reviews.map((item) => (
              <article key={item.review_id} className="admin-location-card admin-review-report">
                <div className="admin-location-content">
                  <span className="location-detail-type">{item.rating} sao · Ảnh chờ duyệt</span>
                  <h2><Link to={`/locations/${item.location_id}`}>{item.location_name}</Link></h2>
                  <p><strong>{item.reviewer_name || 'Người dùng'}</strong></p>
                  {item.comment && <p>{item.comment}</p>}
                  <small>{new Date(item.created_at).toLocaleString('vi-VN')}</small>
                  <SubmissionPhoto reviewId={item.review_id} className="admin-report-photo" alt={`Ảnh đánh giá của ${item.reviewer_name || 'người dùng'}`} />
                </div>
                <div className="admin-location-actions">
                  <button type="button" className="btn btn-primary" disabled={busy !== ''} onClick={() => moderateReview(item)}>
                    <Icon name="check" size={16} /> {busy === `approve-${item.review_id}` ? 'Đang duyệt...' : 'Duyệt đánh giá'}
                  </button>
                  <button type="button" className="btn btn-danger-ghost" disabled={busy !== ''} onClick={() => { setRejecting({ kind: 'review', item }); setReason(''); }}>
                    Từ chối
                  </button>
                </div>
              </article>
            ))}
            </div>
          </>
        )
      ) : (
        reports.length === 0 ? <EmptyState title="Không có báo cáo chờ xử lý" message="Báo cáo đánh giá mới sẽ xuất hiện tại đây." /> : (
          <>
            <div className="admin-location-bulk-actions">
              <button type="button" className="btn btn-ghost" disabled={busy !== ''} onClick={bulkDismissReports}>
                Bỏ tất cả
              </button>
            </div>
            <div className="admin-location-list">
            {reports.map((report) => (
              <article key={report.report_id} className="admin-location-card admin-review-report">
                <div className="admin-location-content">
                  <span className="location-detail-type">{report.reason.replaceAll('_', ' ')}</span>
                  <h2><Link to={`/locations/${report.location_id}`}>{report.location_name}</Link></h2>
                  <p><strong>{report.reviewer_name || 'Người dùng'} · {report.rating} sao</strong></p>
                  {report.comment && <p>{report.comment}</p>}
                  {report.description && <p className="admin-report-description">Người báo cáo: {report.description}</p>}
                  {report.photo_url && <img className="admin-report-photo" src={locationImageUrl(report.photo_url)} alt="Ảnh bị báo cáo" />}
                </div>
                <div className="admin-location-actions">
                  <button type="button" className="btn btn-danger-ghost" disabled={busy !== ''} onClick={() => resolveReport(report.report_id, 'hide')}>
                    {busy === `hide-${report.report_id}` ? 'Đang ẩn...' : 'Ẩn đánh giá'}
                  </button>
                  <button type="button" className="btn btn-ghost" disabled={busy !== ''} onClick={() => resolveReport(report.report_id, 'dismiss')}>
                    {busy === `dismiss-${report.report_id}` ? 'Đang xử lý...' : 'Bỏ qua'}
                  </button>
                </div>
              </article>
            ))}
            </div>
          </>
        )
      )}

      {editing && (
        <Modal title={`Chỉnh sửa đề xuất: ${editing.proposed_name}`} onClose={() => setEditing(null)} wide>
          <form onSubmit={approve}>
            {editing.provider === 'osm' && <p className="page-hint">Tên gốc trên OpenStreetMap: {editing.osm_name}</p>}
            <label className="field"><span>Tên địa điểm *</span>
              <input required maxLength={150} value={editForm.proposed_name} onChange={(event) => setEditForm((prev) => ({ ...prev, proposed_name: event.target.value }))} />
            </label>
            <label className="field"><span>Địa chỉ</span>
              <input maxLength={500} value={editForm.proposed_address} onChange={(event) => setEditForm((prev) => ({ ...prev, proposed_address: event.target.value }))} />
            </label>
            <label className="field"><span>Mô tả</span>
              <textarea rows="4" maxLength={2000} value={editForm.description} onChange={(event) => setEditForm((prev) => ({ ...prev, description: event.target.value }))} />
            </label>
            {editing.has_initial_photo && (
              <SubmissionPhoto submissionId={editing.submission_id} className="admin-submission-photo" alt={`Ảnh hiện tại cho ${editing.proposed_name}`} />
            )}
            <label className="field"><span>Thay ảnh (không bắt buộc)</span>
              <input type="file" accept={PHOTO_ACCEPT} onChange={choosePhoto} />
            </label>
            {photo && <p className="page-hint">Ảnh mới: {photo.name}</p>}
            <div className="modal-actions">
              <button type="button" className="btn btn-ghost" onClick={() => setEditing(null)}>Hủy</button>
              <button type="submit" className="btn btn-primary" disabled={busy !== ''}>
                <Icon name="check" size={16} /> {busy === `approve-${editing.submission_id}` ? 'Đang duyệt...' : 'Lưu chỉnh sửa & duyệt'}
              </button>
            </div>
          </form>
        </Modal>
      )}

      {rejecting && (
        <Modal
          title={`Từ chối: ${rejecting.kind === 'submission' ? rejecting.item.proposed_name : rejecting.item.location_name}`}
          onClose={() => setRejecting(null)}
        >
          <form onSubmit={reject}>
            <label className="field"><span>Lý do từ chối (không bắt buộc)</span><textarea rows="4" maxLength="1000" value={reason} onChange={(event) => setReason(event.target.value)} /></label>
            <div className="modal-actions">
              <button type="button" className="btn btn-ghost" onClick={() => setRejecting(null)}>Hủy</button>
              <button type="submit" className="btn btn-danger-ghost" disabled={busy !== ''}>{busy ? 'Đang xử lý...' : 'Xác nhận từ chối'}</button>
            </div>
          </form>
        </Modal>
      )}
    </div>
  );
}
