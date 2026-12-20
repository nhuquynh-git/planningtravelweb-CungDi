import { useEffect, useState } from 'react';
import { Link, NavLink, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../contexts/AuthContext';
import { notificationService } from '../services/notificationService';
import { adminLocationService } from '../services/adminLocationService';
import { creditService } from '../services/creditService';
import Icon from './Icons';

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
  const [adminQueues, setAdminQueues] = useState({ userId: null, locations: 0, credits: 0 });
  const isAdmin = user?.groups?.some((group) => ['admin', 'superadmin'].includes(group));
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

  useEffect(() => {
    if (!isAuthenticated || !isAdmin) {
      return undefined;
    }
    let active = true;
    const refresh = () => {
      Promise.all([
        adminLocationService.pendingCounts(),
        creditService.adminOrders({ status: 'pending_review', per_page: 1 }),
      ]).then(([locations, orders]) => {
        if (active) {
          setAdminQueues({
            userId: user.id,
            locations: Number(locations.submissions || 0) + Number(locations.reviews || 0),
            credits: Number(orders.pagination?.total || 0),
          });
        }
      }).catch(() => { /* Không chặn menu khi không tải được số hàng đợi. */ });
    };
    refresh();
    window.addEventListener('admin-queues:changed', refresh);
    return () => {
      active = false;
      window.removeEventListener('admin-queues:changed', refresh);
    };
  }, [isAuthenticated, isAdmin, location.pathname, user?.id]);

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
                <span className="avatar">{initials}</span>
              </button>
              {userOpen && (
                <div className="user-dropdown">
                  <strong>{user?.username || user?.email}</strong>
                  <span>{user?.groups?.some((group) => ['admin', 'superadmin'].includes(group)) ? 'admin' : 'standard user'}</span>
                  <button type="button" onClick={() => { setUserOpen(false); navigate('/my-plans'); }}>
                    <Icon name="plan" size={18} /> Plan của tôi
                  </button>
                  <button type="button" onClick={() => { setUserOpen(false); navigate('/profile'); }}>
                    <Icon name="users" size={18} /> Hồ sơ
                  </button>
                  {user?.groups?.some((group) => ['admin', 'superadmin'].includes(group)) && (
                    <>
                      <button type="button" onClick={() => { setUserOpen(false); navigate('/admin'); }}>
                        <Icon name="users" size={18} /> Trang quản trị
                      </button>
                      <button type="button" onClick={() => { setUserOpen(false); navigate('/admin/locations'); }}>
                        <Icon name="check" size={18} /> Duyệt địa điểm
                        {adminQueues.userId === user?.id && adminQueues.locations > 0 && <span className="admin-queue-badge" role="status" aria-atomic="true" aria-label={`${adminQueues.locations} mục chờ duyệt`}>{adminQueues.locations > 99 ? '99+' : adminQueues.locations}</span>}
                      </button>
                      <button type="button" onClick={() => { setUserOpen(false); navigate('/admin/credit-orders'); }}>
                        <Icon name="wallet" size={18} /> Đối soát lượt Premium
                        {adminQueues.userId === user?.id && adminQueues.credits > 0 && <span className="admin-queue-badge" role="status" aria-atomic="true" aria-label={`${adminQueues.credits} đơn chờ đối soát`}>{adminQueues.credits > 99 ? '99+' : adminQueues.credits}</span>}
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
