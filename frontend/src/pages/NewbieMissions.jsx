import { useEffect, useState } from 'react';
import Icon from '../components/Icons';
import { LoadingStatus } from '../components';
import { newbieMissionService } from '../services/newbieMissionService';
import './NewbieMissions.css';

const STATUS_LABELS = {
  pending: 'Chờ admin xác minh',
  valid: 'Đã xác minh hợp lệ · chờ cộng lượt',
  invalid: 'Admin chưa xác minh hợp lệ',
  rewarded: 'Đã cộng 1 lượt Premium',
};

function escapeXml(value) {
  return String(value).replace(/[<>&'"]/g, (character) => ({
    '<': '&lt;', '>': '&gt;', '&': '&amp;', "'": '&apos;', '"': '&quot;',
  })[character]);
}

function completionDate(value) {
  return new Intl.DateTimeFormat('vi-VN', {
    dateStyle: 'long',
    timeZone: 'Asia/Ho_Chi_Minh',
  }).format(new Date(`${value.replace(' ', 'T')}Z`));
}

function downloadCertificate(certificate) {
  const name = escapeXml(certificate.display_name);
  const date = escapeXml(completionDate(certificate.completed_at));
  const code = escapeXml(certificate.code);
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="850" viewBox="0 0 1200 850">
    <rect width="1200" height="850" fill="#f3fbf9"/>
    <rect x="36" y="36" width="1128" height="778" rx="28" fill="#fff" stroke="#0e6b73" stroke-width="5"/>
    <rect x="58" y="58" width="1084" height="734" rx="20" fill="none" stroke="#a9d8d1" stroke-width="2"/>
    <text x="600" y="190" text-anchor="middle" fill="#0e6b73" font-family="Arial,sans-serif" font-size="54" font-weight="700">CÙNG ĐI</text>
    <text x="600" y="300" text-anchor="middle" fill="#183f45" font-family="Arial,sans-serif" font-size="42" font-weight="700">CHỨNG NHẬN HOÀN THÀNH</text>
    <text x="600" y="365" text-anchor="middle" fill="#557176" font-family="Arial,sans-serif" font-size="30">NHIỆM VỤ TÂN THỦ</text>
    <path d="M340 410 H860" stroke="#a9d8d1" stroke-width="3"/>
    <text x="600" y="500" text-anchor="middle" fill="#183f45" font-family="Arial,sans-serif" font-size="44" font-weight="700">${name}</text>
    <text x="600" y="568" text-anchor="middle" fill="#557176" font-family="Arial,sans-serif" font-size="25">Đã hoàn thành chuỗi nhiệm vụ dành cho người dùng mới</text>
    <text x="600" y="635" text-anchor="middle" fill="#183f45" font-family="Arial,sans-serif" font-size="25">Ngày hoàn thành: ${date}</text>
    <text x="600" y="738" text-anchor="middle" fill="#557176" font-family="Arial,sans-serif" font-size="20">Mã chứng nhận: ${code}</text>
  </svg>`;
  const url = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml;charset=utf-8' }));
  const link = document.createElement('a');
  link.href = url;
  link.download = `chung-nhan-nhiem-vu-tan-thu-${certificate.code}.svg`;
  link.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export default function NewbieMissions() {
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    let active = true;
    newbieMissionService.summary()
      .then((summary) => { if (active) setData(summary); })
      .catch((err) => { if (active) setError(err.message); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, []);

  if (loading) return <div className="page-shell"><LoadingStatus label="Đang tải nhiệm vụ tân thủ..." /></div>;
  if (error) return <div className="page-shell"><div className="inline-error" role="alert">{error}</div></div>;
  if (!data) return null;

  const completedCount = data.missions.filter((mission) => mission.completed).length;
  const percent = Math.round((completedCount / data.missions.length) * 100);
  const certificate = data.certificate;

  return (
    <div className="page-shell newbie-mission-page">
      <header className="newbie-mission-header">
        <span className="section-eyebrow">CÙNG ĐI · HÀNH TRÌNH ĐẦU TIÊN</span>
        <h1>Nhiệm vụ tân thủ</h1>
        <p>Khám phá các chức năng chính của Cùng Đi. Mỗi tài khoản chỉ tham gia và nhận chứng nhận một lần.</p>
        <p className="page-hint">Chỉ tính hoạt động phát sinh từ {completionDate(data.campaign_started_at)} trở đi.</p>
      </header>

      <section className="newbie-progress-card" aria-label="Tiến độ nhiệm vụ">
        <div className="newbie-progress-heading">
          <strong>{certificate ? 'Đã hoàn thành chuỗi nhiệm vụ' : `${completedCount} / ${data.missions.length} nhiệm vụ hoàn thành`}</strong>
          <span>{certificate ? '100%' : `${percent}%`}</span>
        </div>
        <div className="newbie-progress-track"><span style={{ width: `${certificate ? 100 : percent}%` }} /></div>
        <div className="newbie-mission-list">
          {data.missions.map((mission) => (
            <article className={`newbie-mission-row ${mission.completed ? 'is-complete' : ''}`} key={mission.id}>
              <span className="newbie-mission-check" aria-hidden="true">
                {mission.completed ? <Icon name="check" size={16} /> : <span />}
              </span>
              <div className="newbie-mission-copy">
                <strong>{mission.title}</strong>
                <span>{mission.current} / {mission.target}</span>
              </div>
              <div className="newbie-mission-mini-track" aria-hidden="true">
                <span style={{ width: `${Math.min(100, (mission.current / mission.target) * 100)}%` }} />
              </div>
            </article>
          ))}
        </div>
      </section>

      {certificate && (
        <section className="newbie-certificate-section">
          <div className="newbie-certificate newbie-print-area">
            <span className="newbie-certificate-brand">CÙNG ĐI</span>
            <h2>Chứng nhận hoàn thành</h2>
            <p className="newbie-certificate-subtitle">NHIỆM VỤ TÂN THỦ</p>
            <div className="newbie-certificate-rule" />
            <strong className="newbie-certificate-name">{certificate.display_name}</strong>
            <p>Đã hoàn thành chuỗi nhiệm vụ dành cho người dùng mới</p>
            <p>Ngày hoàn thành: {completionDate(certificate.completed_at)}</p>
            <small>Mã chứng nhận: {certificate.code}</small>
          </div>
          <div className="newbie-certificate-actions newbie-print-hide">
            <button type="button" className="btn btn-primary" onClick={() => downloadCertificate(certificate)}>
              <Icon name="download" size={16} /> Tải chứng nhận dạng ảnh
            </button>
            <button type="button" className="btn btn-ghost" onClick={() => window.print()}>
              In / lưu PDF
            </button>
          </div>
          <div className="newbie-form-instructions newbie-print-hide">
            <h2>Nhận lượt Premium</h2>
            <p>Tải ảnh chứng nhận, gửi kèm ảnh và nhận xét trải nghiệm của bạn qua Google Form. Admin sẽ kiểm tra thủ công trước khi cộng 1 lượt Premium.</p>
            {data.google_form_url
              ? <a className="btn btn-primary" href={data.google_form_url} target="_blank" rel="noreferrer">Mở Google Form</a>
              : <p className="page-hint">Liên kết Google Form sẽ được cập nhật sau.</p>}
            {data.verification_status && (
              <p className="newbie-verification-status">
                Trạng thái: <strong>{STATUS_LABELS[data.verification_status] || data.verification_status}</strong>
                {data.reviewed_at && <small> · Cập nhật {completionDate(data.reviewed_at)}</small>}
                {data.rewarded_at && <small> · Đã cộng {completionDate(data.rewarded_at)}</small>}
              </p>
            )}
          </div>
        </section>
      )}
    </div>
  );
}
