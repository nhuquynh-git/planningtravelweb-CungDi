import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '../contexts/AuthContext';
import Icon from '../components/Icons';
import AchievementStars from '../components/AchievementStars';
import { API_ORIGIN } from '../services/apiConfig';
import { LoadingStatus } from '../components';
import { achievementService } from '../services/achievementService';
import { PHOTO_ACCEPT, validatePhoto } from '../utils/photo';

const EDITABLE = [
  { key: 'display_name', label: 'Tên', placeholder: 'Tên hiển thị' },
  { key: 'phone', label: 'Điện thoại', placeholder: 'Số điện thoại' },
  { key: 'bio', label: 'Giới thiệu', placeholder: 'Mô tả ngắn về bạn' },
];

export default function Profile() {
  const navigate = useNavigate();
  const { user, loading, fetchCurrentUser, updateProfile, changePassword, uploadAvatar, logout } = useAuth();
  const [editing, setEditing] = useState(null);
  const [draft, setDraft] = useState('');
  const [passwordOpen, setPasswordOpen] = useState(false);
  const [passwords, setPasswords] = useState({ current_password: '', new_password: '', confirm_password: '' });
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [failedAvatar, setFailedAvatar] = useState('');
  const [achievementStars, setAchievementStars] = useState(0);

  useEffect(() => {
    if (!loading) fetchCurrentUser();
  }, [loading, fetchCurrentUser]);

  useEffect(() => {
    let active = true;
    achievementService.summary()
      .then((data) => { if (active) setAchievementStars(data.stars ?? 0); })
      .catch(() => {});
    return () => { active = false; };
  }, []);

  const handleAvatar = async (event) => {
    const file = event.target.files?.[0];
    event.target.value = '';
    try {
      validatePhoto(file);
      setBusy(true);
      setError('');
      const result = await uploadAvatar(file);
      if (!result.success) throw new Error(result.error || 'Upload thất bại');
      setMessage('Đã cập nhật ảnh đại diện.');
      setFailedAvatar('');
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  if (loading || !user) return <div className="page-shell"><LoadingStatus label="Đang tải hồ sơ..." /></div>;

  const profile = user.profile ?? {};
  const stats = user.stats ?? {};
  const avatar = profile.avatar || stats.avatar_url || '';
  const apiOrigin = API_ORIGIN;
  const avatarSrc = avatar ? (avatar.startsWith('/') ? apiOrigin + avatar : avatar) : '';
  const displayName = profile.display_name || stats.name || user.username || user.email;

  const startEdit = (key) => {
    setEditing(key);
    setDraft(key === 'username' ? user.username ?? '' : profile[key] ?? '');
    setMessage('');
    setError('');
  };

  const savePassword = async (event) => {
    event.preventDefault();
    if (passwords.new_password.length < 8) {
      setError('Mật khẩu mới phải có ít nhất 8 ký tự');
      return;
    }
    if (passwords.new_password !== passwords.confirm_password) {
      setError('Mật khẩu nhập lại không khớp');
      return;
    }

    setBusy(true);
    setError('');
    try {
      const result = await changePassword(passwords);
      if (!result.success) throw new Error(result.error || 'Đổi mật khẩu thất bại');
      setMessage(result.message || 'Đổi mật khẩu thành công.');
      setPasswords({ current_password: '', new_password: '', confirm_password: '' });
      setPasswordOpen(false);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  const save = async () => {
    setBusy(true);
    setError('');
    try {
      const result = await updateProfile({ [editing]: draft });
      if (!result.success) throw new Error(result.error || 'Cập nhật thất bại');
      setMessage('Đã lưu thay đổi.');
      setEditing(null);
      await fetchCurrentUser();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  const handleLogout = async () => {
    await logout();
    navigate('/');
  };

  return (
    <div className="page-shell profile-page">
      <div className="page-heading">
        <div>
          <h2>Hồ sơ của tôi</h2>
          <p>Quản lý thông tin tài khoản và kết quả hoạt động của bạn.</p>
        </div>
      </div>
      {message && <div className="inline-success">{message}</div>}
      {error && <div className="inline-error">{error}</div>}

      <div className="profile-layout">
        <aside className="profile-side">
          {avatarSrc && failedAvatar !== avatar ? (
            <img className="profile-avatar" src={avatarSrc} alt="Avatar" onError={() => setFailedAvatar(avatar)} />
          ) : (
            <div className="profile-avatar profile-avatar-fallback">{displayName.slice(0, 1).toUpperCase()}</div>
          )}
          <h3>{displayName}</h3>
          <span>@{user.username || user.email}</span>
          <AchievementStars stars={achievementStars} />
          <label className="avatar-upload">
            <input type="file" accept={PHOTO_ACCEPT} onChange={handleAvatar} disabled={busy} />
            <span>{busy ? 'Đang tải...' : 'Đổi ảnh đại diện'}</span>
          </label>
          <button type="button" className="btn btn-ghost" onClick={handleLogout}>
            <Icon name="logout" size={16} /> Đăng xuất
          </button>
        </aside>

        <section className="profile-main">
          <h3>Thông tin tài khoản</h3>
          <div className="profile-rows">
            <InfoRow
              label="Tên tài khoản"
              value={user.username || '—'}
              editable
              isEditing={editing === 'username'}
              draft={draft}
              placeholder="Tên tài khoản"
              busy={busy}
              onEdit={() => startEdit('username')}
              onChange={setDraft}
              onSave={save}
              onCancel={() => setEditing(null)}
            />
            {EDITABLE.map((field) => (
              <InfoRow
                key={field.key}
                label={field.label}
                value={profile[field.key] || '—'}
                editable
                isEditing={editing === field.key}
                draft={draft}
                placeholder={field.placeholder}
                busy={busy}
                onEdit={() => startEdit(field.key)}
                onChange={(v) => setDraft(v)}
                onSave={save}
                onCancel={() => setEditing(null)}
              />
            ))}
            <InfoRow label="Email" value={user.email} />
            <InfoRow label="Mật khẩu" value="••••••••">
              <button type="button" className="btn btn-sm btn-ghost" onClick={() => {
                setPasswordOpen((open) => !open);
                setError('');
                setMessage('');
              }}>
                <Icon name="edit" size={15} /> Đổi
              </button>
            </InfoRow>
            {passwordOpen && (
              <form className="profile-password-form" onSubmit={savePassword}>
                {[
                  ['current_password', 'Mật khẩu hiện tại'],
                  ['new_password', 'Mật khẩu mới'],
                  ['confirm_password', 'Nhập lại mật khẩu mới'],
                ].map(([key, label]) => (
                  <label className="profile-password-field" key={key}>
                    <span className="profile-label">{label}</span>
                    <input
                      className="profile-input"
                      type="password"
                      autoComplete={key === 'current_password' ? 'current-password' : 'new-password'}
                      value={passwords[key]}
                      onChange={(event) => setPasswords({ ...passwords, [key]: event.target.value })}
                      required
                      disabled={busy}
                    />
                  </label>
                ))}
                <span className="profile-row-actions">
                  <button type="button" className="btn btn-sm btn-ghost" onClick={() => setPasswordOpen(false)}>Hủy</button>
                  <button type="submit" className="btn btn-sm btn-primary" disabled={busy}>
                    {busy ? 'Đang lưu...' : 'Lưu mật khẩu'}
                  </button>
                </span>
              </form>
            )}
          </div>

          <div className="profile-stats">
            <StatCard icon="premium" value={achievementStars} label="Sao thành tựu" tone="yellow" />
            <StatCard icon="premium" value={stats.premium_credits ?? 0} label="Lượt Premium" tone="yellow" />
            <StatCard icon="plan" value={stats.plans_created ?? 0} label="Plan đã tạo" tone="teal" />
            <StatCard icon="users" value={stats.plans_joined ?? 0} label="Plan đang tham gia" tone="teal" />
            <StatCard icon="globe" value={stats.public_plans ?? 0} label="Plan công khai" tone="teal" />
            <StatCard icon="calendar" value={stats.member_since ? stats.member_since.slice(0, 10) : '—'} label="Ngày tham gia" tone="plain" />
          </div>
        </section>
      </div>
    </div>
  );
}

function InfoRow({ label, value, editable = false, isEditing = false, draft, placeholder, busy, onEdit, onChange, onSave, onCancel, children }) {
  return (
    <div className="profile-row">
      <div className="profile-row-main">
        <span className="profile-label">{label}</span>
        {isEditing ? (
          <input
            className="profile-input"
            value={draft}
            placeholder={placeholder}
            onChange={(e) => onChange(e.target.value)}
            aria-label={label}
          />
        ) : (
          <strong>{value}</strong>
        )}
      </div>
      {editable && !isEditing && (
        <button type="button" className="icon-button" aria-label={`Sửa ${label}`} onClick={onEdit}><Icon name="edit" size={16} /></button>
      )}
      {isEditing && (
        <span className="profile-row-actions">
          <button type="button" className="btn btn-sm btn-ghost" onClick={onCancel}>Hủy</button>
          <button type="button" className="btn btn-sm btn-primary" disabled={busy} onClick={onSave}>Lưu</button>
        </span>
      )}
      {children}
    </div>
  );
}

function StatCard({ icon, value, label, tone }) {
  return (
    <div className={`stat-card stat-${tone}`}>
      <span className="stat-icon"><Icon name={icon} size={18} /></span>
      <strong>{value}</strong>
      <small>{label}</small>
    </div>
  );
}
