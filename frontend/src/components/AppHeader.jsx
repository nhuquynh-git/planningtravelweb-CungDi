import { useEffect, useState } from 'react';
import { Link, NavLink, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../contexts/AuthContext';
import { notificationService } from '../services/notificationService';
import Icon from './Icons';
import UserAvatar from './UserAvatar';
import AchievementStars from './AchievementStars';
import logoFinal from '../assets/logo_final_background.png';

const TABS = [
  { to: '/', label: 'Khám phá plan', icon: 'compass', end: true },
  { to: '/locations', label: 'Địa điểm', icon: 'pin' },
  { to: '/mini-games', label: 'Gợi ý mini game', icon: 'game' },
  { to: '/smart-plan', label: 'Smart Plan', icon: 'calendar' },
  { to: '/premium', label: 'Premium', icon: 'premium' },
];

export default function AppHeader() {
  const { user, isAuthenticated, logout } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [menuOpen, setMenuOpen] = useState(false);
  const [userOpen, setUserOpen] = useState(false);
  const [unread, setUnread] = useState(0);
  const initials = (user?.username || user?.email || 'U').slice(0, 1).toUpperCase();

  useEffect(() => {
    if (!isAuthenticated) {
      setUnread(0);
      return undefined;
    }
    let active = true;
    const refresh = () => {
      notificationService.unreadCount()
        .then((count) => { if (active) setUnread(count); })
        .catch(() => { /* badge lỗi không chặn điều hướng */ });
    };
    refresh();
    window.addEventListener('notifications:changed', refresh);
    return () => {
      active = false;
      window.removeEventListener('notifications:changed', refresh);
    };
  }, [isAuthenticated, location.pathname]);

  const handleLogout = async () => {
    setUserOpen(false);
    await logout();
    navigate('/');
  };

  return (
    <header className="app-header">
      <div className="header-inner">
        <Link to="/" className="brand" aria-label="Cùng Đi - trang chủ">
          <span className="brand-logo-frame">
            <img className="brand-logo" src={logoFinal} alt="Cùng Đi" />
          </span>
        </Link>

        <nav className={`main-nav ${menuOpen ? 'is-open' : ''}`} aria-label="Điều hướng chính">
          {TABS.map((tab) => (
            <NavLink
              key={tab.to}
              to={tab.to}
              end={tab.end}
              className={({ isActive }) => `nav-tab ${isActive ? 'is-active' : ''}`}
              onClick={() => setMenuOpen(false)}
            >
              <Icon name={tab.icon} size={18} />
              <span>{tab.label}</span>
            </NavLink>
          ))}
        </nav>

        <div className="header-actions">
          <button className="icon-button" type="button" aria-label="Thông báo" onClick={() => navigate('/notifications')}>
            <Icon name="bell" />
            {unread > 0 && <span className="notif-bell-badge">{unread > 99 ? '99+' : unread}</span>}
          </button>
          {isAuthenticated ? (
            <div className="user-menu">
              <button
                type="button"
                className="avatar-button"
                aria-expanded={userOpen}
                aria-label="Mở menu người dùng"
                onClick={() => setUserOpen((v) => !v)}
              >
                <UserAvatar className="avatar" name={initials} src={user?.avatar_url} />
              </button>
              {userOpen && (
                <div className="user-dropdown">
                  <strong>{user?.username || user?.email}</strong>
                  <AchievementStars stars={user?.stats?.achievement_stars} />
                  <span>{user?.groups?.some((group) => ['admin', 'superadmin'].includes(group)) ? 'admin' : 'standard user'}</span>
                  <button type="button" onClick={() => { setUserOpen(false); navigate('/my-plans'); }}>
                    <Icon name="plan" size={18} /> Plan của tôi
                  </button>
                  <button type="button" onClick={() => { setUserOpen(false); navigate('/profile'); }}>
                    <Icon name="users" size={18} /> Hồ sơ
                  </button>
                  <button type="button" onClick={() => { setUserOpen(false); navigate('/achievements'); }}>
                    <Icon name="premium" size={18} /> Thành tựu
                  </button>
                  <button type="button" onClick={() => { setUserOpen(false); navigate('/newbie-mission'); }}>
                    <Icon name="check" size={18} /> Nhiệm vụ tân thủ
                  </button>
                  {user?.groups?.some((group) => ['admin', 'superadmin'].includes(group)) && (
                    <>
                      <button type="button" onClick={() => { setUserOpen(false); navigate('/admin'); }}>
                        <Icon name="users" size={18} /> Trang quản trị
                      </button>
                    </>
                  )}
                  <button type="button" onClick={handleLogout}>
                    <Icon name="logout" size={18} /> Đăng xuất
                  </button>
                </div>
              )}
            </div>
          ) : (
            <>
              <Link className="header-login" to="/login">Đăng nhập</Link>
              <Link className="header-register" to="/register">Đăng ký</Link>
            </>
          )}
          <button
            className="icon-button menu-toggle"
            type="button"
            aria-label="Mở menu"
            aria-expanded={menuOpen}
            onClick={() => setMenuOpen((v) => !v)}
          >
            <Icon name="menu" />
          </button>
        </div>
      </div>
    </header>
  );
}
