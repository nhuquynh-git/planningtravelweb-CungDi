import { BrowserRouter, Routes, Route, Navigate, Outlet } from 'react-router-dom';
import { AuthProvider, useAuth } from './contexts/AuthContext';
import { AppHeader } from './components';
import TravelSmartPlan from './components/TravelSmartPlan';
import NewbieMissionWidget from './components/NewbieMissionWidget';
import Login from './pages/Login';
import Register from './pages/Register';
import ForgotPassword from './pages/ForgotPassword';
import SetPassword from './pages/SetPassword';
import Home from './pages/Home';
import MyPlans from './pages/MyPlans';
import Locations from './pages/Locations';
import LocationDetail from './pages/LocationDetail';
import LocationSuggestion from './pages/LocationSuggestion';
import AdminLocations from './pages/AdminLocations';
import PlanCreate from './pages/PlanCreate';
import PlanDetail from './pages/PlanDetail';
import Profile from './pages/Profile';
import MiniGames from './pages/MiniGames';
import MiniGameDetail from './pages/MiniGameDetail';
import Premium from './pages/Premium';
import PremiumHistory from './pages/PremiumHistory';
import Achievements from './pages/Achievements';
import NewbieMissions from './pages/NewbieMissions';
import AdminCredits from './pages/AdminCredits';
import AdminConsole from './pages/AdminConsole';
import Notifications from './pages/Notifications';
import './App.css';

function LoadingScreen() {
  return (
    <div className="app-loading">
      <div className="loading-spinner" />
      <p>Đang tải...</p>
    </div>
  );
}

/** Cần đăng nhập. Tài khoản Google/Facebook chưa đặt mật khẩu -> /set-password. */
function ProtectedRoute({ children }) {
  const { isAuthenticated, loading, needsPasswordSetup } = useAuth();
  if (loading) return <LoadingScreen />;
  if (!isAuthenticated) return <Navigate to="/login" replace />;
  if (needsPasswordSetup) return <Navigate to="/set-password" replace />;
  return children;
}

function AdminRoute({ children }) {
  const { user, isAuthenticated, loading } = useAuth();
  if (loading) return <LoadingScreen />;
  if (!isAuthenticated) return <Navigate to="/login" replace />;
  if (!user?.groups?.some((group) => ['admin', 'superadmin'].includes(group))) return <Navigate to="/" replace />;
  return children;
}

/** Trang công khai (login, quên mật khẩu). */
function PublicRoute({ children }) {
  const { isAuthenticated, loading, needsPasswordSetup } = useAuth();
  if (loading) return <LoadingScreen />;
  if (isAuthenticated) return <Navigate to={needsPasswordSetup ? '/set-password' : '/'} replace />;
  return children;
}

function SiteLayout() {
  return (
    <div className="site-shell">
      <AppHeader />
      <main className="site-main"><Outlet /></main>
      <footer className="site-footer">
        <span>© Cùng Đi</span>
        <span>Giới thiệu · Điều khoản · Bảo mật · Liên hệ</span>
      </footer>
    </div>
  );
}

function AppRoutes() {
  return (
    <>
      <Routes>
        <Route path="/login" element={<PublicRoute><Login /></PublicRoute>} />
        <Route path="/register" element={<Register />} />
        <Route path="/forgot-password" element={<PublicRoute><ForgotPassword /></PublicRoute>} />
        <Route path="/set-password" element={<SetPassword />} />

        <Route element={<SiteLayout />}>
          <Route path="/" element={<Home />} />
          <Route path="/locations" element={<Locations />} />
          <Route path="/locations/suggest" element={<ProtectedRoute><LocationSuggestion /></ProtectedRoute>} />
          <Route path="/locations/suggest/:locationId" element={<ProtectedRoute><LocationSuggestion /></ProtectedRoute>} />
          <Route path="/locations/:id" element={<LocationDetail />} />
          <Route path="/my-plans" element={<ProtectedRoute><MyPlans /></ProtectedRoute>} />
          <Route path="/admin/locations" element={<AdminRoute><AdminLocations /></AdminRoute>} />
          <Route path="/admin/credit-orders" element={<AdminRoute><AdminCredits /></AdminRoute>} />
          <Route path="/admin/credit-orders/:orderId" element={<AdminRoute><AdminCredits /></AdminRoute>} />
          <Route path="/admin" element={<AdminRoute><AdminConsole /></AdminRoute>} />
          <Route path="/plans/new" element={<ProtectedRoute><PlanCreate /></ProtectedRoute>} />
          <Route path="/plans/:id" element={<PlanDetail />} />
          <Route path="/smart-plan" element={<ProtectedRoute><div className="page-shell smart-plan-page"><TravelSmartPlan /></div></ProtectedRoute>} />
          <Route path="/profile" element={<ProtectedRoute><Profile /></ProtectedRoute>} />
          <Route path="/achievements" element={<ProtectedRoute><Achievements /></ProtectedRoute>} />
          <Route path="/newbie-mission" element={<ProtectedRoute><NewbieMissions /></ProtectedRoute>} />
          <Route path="/mini-games" element={<MiniGames />} />
          <Route path="/mini-games/:id" element={<MiniGameDetail />} />
          <Route path="/premium" element={<Premium />} />
          <Route path="/premium/history" element={<ProtectedRoute><PremiumHistory /></ProtectedRoute>} />
          <Route path="/notifications" element={<ProtectedRoute><Notifications /></ProtectedRoute>} />
        </Route>

        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
      <NewbieMissionWidget />
    </>
  );
}

export default function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <AppRoutes />
      </AuthProvider>
    </BrowserRouter>
  );
}
