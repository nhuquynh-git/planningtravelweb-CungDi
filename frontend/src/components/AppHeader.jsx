import { useState } from 'react';
import { Link, NavLink, useNavigate } from 'react-router-dom';
import { useAuth } from '../contexts/AuthContext';
import Icon from './Icons';

const TABS = [
  { to: '/', label: 'Khám phá plan', icon: 'compass', end: true },
  { to: '/my-plans', label: 'Plan của tôi', icon: 'plan' },
  { to: '/mini-games', label: 'Gợi ý mini game', icon: 'game' },
  { to: '/premium', label: 'Premium', icon: 'premium' },
];

export default function AppHeader() {
  const { user, isAuthenticated, logout } = useAuth();
  const navigate = useNavigate();
  const [menuOpen, setMenuOpen] = useState(false);
  const [userOpen, setUserOpen] = useState(false);
  const initials = (user?.username || user?.email || 'U').slice(0, 1).toUpperCase();

  const handleLogout = async () => {
    setUserOpen(false);
    await logout();
    navigate('/');
  };

  return (
    <header className="app-header">
      <div className="header-inner">
        <Link to="/" className="brand" aria-label="Cùng Đi - trang chủ">
          <span className="brand-mark">C</span>
          <span className="brand-name">Cùng Đi</span>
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
                <span className="avatar">{initials}</span>
              </button>
              {userOpen && (
                <div className="user-dropdown">
                  <strong>{user?.username || user?.email}</strong>
                  <span>{user?.groups?.includes('admin') ? 'admin' : 'standard user'}</span>
                  <button type="button" onClick={() => { setUserOpen(false); navigate('/my-plans'); }}>
                    <Icon name="plan" size={18} /> Plan của tôi
                  </button>
                  <button type="button" onClick={() => { setUserOpen(false); navigate('/profile'); }}>
                    <Icon name="users" size={18} /> Hồ sơ
                  </button>
                  <button type="button" onClick={handleLogout}>
                    <Icon name="logout" size={18} /> Đăng xuất
                  </button>
                </div>
              )}
            </div>
          ) : (
            <Link className="header-login" to="/login">Đăng nhập</Link>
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
