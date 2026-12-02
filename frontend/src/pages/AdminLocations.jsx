import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { EmptyState, LoadingStatus, Modal } from '../components';
import SubmissionPhoto from '../components/SubmissionPhoto';
import Icon from '../components/Icons';
import { adminLocationService } from '../services/adminLocationService';
import { locationImageUrl, locationTypeLabel } from './locationUtils';
import './Locations.css';

export default function AdminLocations() {
  const [activeTab, setActiveTab] = useState('submissions');
  const [submissions, setSubmissions] = useState([]);
  const [reports, setReports] = useState([]);
  const [loaded, setLoaded] = useState(false);
  const [busy, setBusy] = useState('');
  const [error, setError] = useState('');
  const [rejecting, setRejecting] = useState(null);
  const [reason, setReason] = useState('');
  const loading = !loaded;

  const load = async () => {
    try {
      const [submissionData, reportData] = await Promise.all([
        adminLocationService.submissions(),
        adminLocationService.reports(),
      ]);
      setSubmissions(submissionData.submissions ?? []);
      setReports(reportData.reports ?? []);
    } catch (err) {
      setError(err.message);
    } finally {
      setLoaded(true);
    }
  };

  useEffect(() => {
    let active = true;
    Promise.all([adminLocationService.submissions(), adminLocationService.reports()])
      .then(([submissionData, reportData]) => {
        if (active) {
          setSubmissions(submissionData.submissions ?? []);
          setReports(reportData.reports ?? []);
        }
      })
      .catch((err) => { if (active) setError(err.message); })
      .finally(() => { if (active) setLoaded(true); });
    return () => { active = false; };
  }, []);

  const approve = async (id) => {
    setBusy(`approve-${id}`);
    setError('');
    try {
      await adminLocationService.approve(id);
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
    setBusy(`reject-${rejecting.submission_id}`);
    setError('');
    try {
      await adminLocationService.reject(rejecting.submission_id, reason.trim());
      setRejecting(null);
      setReason('');
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  const resolveReport = async (reportId, action) => {
    setBusy(`${action}-${reportId}`);
    setError('');
    try {
      await adminLocationService.resolveReport(reportId, action);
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
          <h1>Duyệt địa điểm</h1>
          <p>Đề xuất mới chỉ xuất hiện công khai sau khi được duyệt.</p>
        </div>
        <Link className="btn btn-ghost" to="/locations">Xem danh bạ</Link>
      </header>

      <div className="locations-tabs admin-location-tabs" role="tablist" aria-label="Hàng đợi kiểm duyệt">
        <button type="button" role="tab" aria-selected={activeTab === 'submissions'} onClick={() => setActiveTab('submissions')}>
          Đề xuất địa điểm <span>{submissions.length}</span>
        </button>
        <button type="button" role="tab" aria-selected={activeTab === 'reports'} onClick={() => setActiveTab('reports')}>
          Báo cáo đánh giá <span>{reports.length}</span>
        </button>
      </div>

      {error && <div className="inline-error" role="alert">{error}</div>}
      {loading ? <LoadingStatus label="Đang tải hàng đợi..." /> : activeTab === 'submissions' ? (
        submissions.length === 0 ? <EmptyState title="Không có đề xuất chờ duyệt" message="Đề xuất mới sẽ xuất hiện tại đây." /> : (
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
                  <button type="button" className="btn btn-primary" disabled={busy !== ''} onClick={() => approve(item.submission_id)}>
                    <Icon name="check" size={16} /> {busy === `approve-${item.submission_id}` ? 'Đang duyệt...' : 'Duyệt công khai'}
                  </button>
                  <button type="button" className="btn btn-danger-ghost" disabled={busy !== ''} onClick={() => { setRejecting(item); setReason(''); }}>
                    Từ chối
                  </button>
                </div>
              </article>
            ))}
          </div>
        )
      ) : (
        reports.length === 0 ? <EmptyState title="Không có báo cáo chờ xử lý" message="Báo cáo đánh giá mới sẽ xuất hiện tại đây." /> : (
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
        )
      )}

      {rejecting && (
        <Modal title={`Từ chối: ${rejecting.proposed_name}`} onClose={() => setRejecting(null)}>
          <form onSubmit={reject}>
            <label className="field"><span>Lý do từ chối *</span><textarea rows="4" maxLength="1000" required value={reason} onChange={(event) => setReason(event.target.value)} /></label>
            <div className="modal-actions">
              <button type="button" className="btn btn-ghost" onClick={() => setRejecting(null)}>Hủy</button>
              <button type="submit" className="btn btn-danger-ghost" disabled={busy !== ''}>{busy ? 'Đang xử lý...' : 'Từ chối đề xuất'}</button>
            </div>
          </form>
        </Modal>
      )}
    </div>
  );
}
