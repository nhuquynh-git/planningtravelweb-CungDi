import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom';
import Icon from '../components/Icons';
import UserAvatar from '../components/UserAvatar';
import AchievementStars from '../components/AchievementStars';
import { API_ORIGIN } from '../services/apiConfig';
import { Modal, LoadingStatus, EmptyState } from '../components';
import ActualExpenseSection from '../components/ActualExpenseSection';
import CityPicker from '../components/CityPicker';
import TravelPlanAssistant from '../components/TravelPlanAssistant';
import { cityLabel } from '../services/cityService';
import { planService } from '../services/planService';
import { locationService } from '../services/locationService';
import { useAuth } from '../contexts/AuthContext';
import { CATEGORIES, PLAN_TYPES, TRAVEL_MODES } from '../constants/enums';
import {
  CATEGORY_LABELS, TRAVEL_MODE_LABELS, TRAVEL_MODE_PHRASES, PLAN_TYPE_LABELS,
  VISIBILITY_LABELS, MEMBER_ROLE_LABELS, PLAN_TIER_LABELS, formatVnd,
} from '../constants/labels';
import { PHOTO_ACCEPT, validatePhoto } from '../utils/photo';
import { getRecentLocationSearches, rememberLocationSearch } from '../utils/recentLocationSearches';
import { locationImageUrl } from './locationUtils';

function formatDistanceMeters(meters) {
  const value = Number(meters);
  if (!Number.isFinite(value) || value < 0) return '';
  if (value < 1000) return `${Math.round(value)} m`;
  const km = (value / 1000).toFixed(1).replace(/\.0$/, '').replace('.', ',');
  return `${km} km`;
}

function routeCardTitle(route) {
  const dayNumber = route.day_number || route.order_index || route.id;
  const name = (route.name || '').trim();
  if (name && !/^ngày\s*\d+$/i.test(name)) return `Route ${dayNumber}: ${name}`;
  return `Route ${dayNumber}`;
}

function formatDurationMinutes(minutes) {
  const value = Math.round(Number(minutes));
  if (!Number.isFinite(value) || value < 0) return '';
  if (value < 60) return `${value} phút`;
  const hours = Math.floor(value / 60);
  const mins = value % 60;
  return mins > 0 ? `${hours} giờ ${mins} phút` : `${hours} giờ`;
}

export default function PlanDetail() {
  const { id } = useParams();
  const navigate = useNavigate();
  const location = useLocation();
  const { user, isAuthenticated, fetchCurrentUser } = useAuth();
  const [plan, setPlan] = useState(null);
  const [cost, setCost] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [busyAction, setBusyAction] = useState('');
  const [pickerRoute, setPickerRoute] = useState(null);
  const [editingItem, setEditingItem] = useState(null);
  const [editingRoute, setEditingRoute] = useState(null);
  const [editingPlan, setEditingPlan] = useState(false);
  const [deleting, setDeleting] = useState(null);
  const [upgrading, setUpgrading] = useState(() => {
    const params = new URLSearchParams(location.search);
    return params.get('upgrade') === '1' || Boolean(location.state?.openUpgrade);
  });
  const [upgradeError, setUpgradeError] = useState('');
  const [upgradeNotice, setUpgradeNotice] = useState(() => {
    const purchased = location.state?.creditPurchased;
    if (purchased && typeof purchased.credits === 'number') {
      return `Đã mua thành công ${purchased.credits} lượt Premium (hiện còn ${purchased.balance} lượt). Bạn có thể xác nhận nâng cấp ngay bên dưới.`;
    }
    return '';
  });
  const upgradingRef = useRef(false);
  const [confirmLeave, setConfirmLeave] = useState(false);
  const [drag, setDrag] = useState(null);
  const [dragOrder, setDragOrder] = useState(null);
  const [dragRouteId, setDragRouteId] = useState(null);
  const [routeDragIds, setRouteDragIds] = useState(null);
  const flipRects = useRef(new Map());
  const [budgetTab, setBudgetTab] = useState(location.state?.budgetTab === 'actual' ? 'actual' : 'estimated');
  const [expenseVersion, setExpenseVersion] = useState(0);

  const fetchData = useCallback(() => Promise.all([planService.detail(id), planService.cost(id)])
    .then(([p, c]) => {
      setPlan(p);
      setCost(c);
      setExpenseVersion((version) => version + 1);
    })
    .catch((err) => setError(err.message))
    .finally(() => setLoading(false)), [id]);
  useEffect(() => { fetchData(); }, [fetchData]);
  useEffect(() => {
    const refreshAfterAiChange = () => { fetchData(); };
    window.addEventListener('plan:updated', refreshAfterAiChange);
    return () => window.removeEventListener('plan:updated', refreshAfterAiChange);
  }, [fetchData]);

  // Deep link từ thông báo "Xem chi phí": mở tab thực tế và cuộn tới phần chi phí.
  useEffect(() => {
    if (location.state?.budgetTab !== 'actual') return;
    const node = document.getElementById('plan-cost');
    if (node) node.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }, [location.state]);

  // Xóa ?upgrade=1 khỏi URL sau khi đã mở hộp thoại nâng cấp (tránh tự bật lại khi F5).
  useEffect(() => {
    const params = new URLSearchParams(location.search);
    if (params.get('upgrade') !== '1') return;
    navigate(location.pathname, { replace: true, state: location.state ?? null });
  }, [location.pathname, location.search, location.state, navigate]);

  // Luôn làm mới thông tin tài khoản khi vào trang để có số lượt Premium mới nhất.
  useEffect(() => { if (isAuthenticated) fetchCurrentUser(); }, [isAuthenticated, fetchCurrentUser]);

  // Cập nhật ngầm: không bật màn hình loading nên trang không bị remount.
  const run = async (fn) => {
    try { await fn(); setError(''); await fetchData(); }
    catch (err) { setError(err.message); }
  };

  // Kéo thả: chụp vị trí các item trước khi đổi thứ tự để chạy hiệu ứng FLIP (item khác trượt chừa chỗ).
  const captureItemRects = useCallback(() => {
    const rects = new Map();
    document.querySelectorAll('[data-route-item-id]').forEach((node) => {
      rects.set(node.dataset.routeItemId, node.getBoundingClientRect().top);
    });
    flipRects.current = rects;
  }, []);

  useLayoutEffect(() => {
    const previous = flipRects.current;
    if (!previous || previous.size === 0) return;
    document.querySelectorAll('[data-route-item-id]').forEach((node) => {
      // Ô đang kéo là "chỗ trống" — nhảy ngay tới vị trí mới, chỉ các địa điểm khác trượt.
      if (drag && Number(node.dataset.routeItemId) === drag.id) {
        node.style.transition = '';
        node.style.transform = '';
        return;
      }
      const before = previous.get(node.dataset.routeItemId);
      if (before === undefined) return;
      const delta = before - node.getBoundingClientRect().top;
      if (Math.abs(delta) < 1) return;
      node.style.transition = 'none';
      node.style.transform = `translateY(${delta}px)`;
      requestAnimationFrame(() => {
        node.style.transition = 'transform 320ms cubic-bezier(.25, .8, .35, 1)';
        node.style.transform = '';
        node.addEventListener('transitionend', () => {
          node.style.transition = '';
          node.style.transform = '';
        }, { once: true });
      });
    });
    flipRects.current = new Map();
  }, [drag, dragOrder]);

  const orderedItemsFor = (route) => {
    if (!dragOrder) return route.items;
    if (dragOrder.sourceRouteId === route.id) {
      const byId = new Map(route.items.map((item) => [item.id, item]));
      return dragOrder.sourceIds.map((itemId) => byId.get(itemId)).filter(Boolean);
    }
    if (dragOrder.targetRouteId === route.id) {
      const byId = new Map(route.items.map((item) => [item.id, item]));
      return dragOrder.targetIds.map((itemId) => byId.get(itemId)).filter(Boolean);
    }
    return route.items;
  };

  const startRouteDrag = (event, route) => {
    event.stopPropagation();
    setDragRouteId(route.id);
    setRouteDragIds((plan?.routes ?? []).map((entry) => entry.id));
  };

  const dragRouteOver = (event) => {
    if (!dragRouteId || !routeDragIds) return;
    event.preventDefault();
    const grid = event.currentTarget;
    const cards = Array.from(grid.querySelectorAll(':scope > .route-card'));
    let insertAt = cards.length;
    for (let index = 0; index < cards.length; index += 1) {
      const rect = cards[index].getBoundingClientRect();
      if (event.clientX < rect.left + rect.width / 2) {
        insertAt = index;
        break;
      }
    }
    const ids = routeDragIds.filter((id) => id !== dragRouteId);
    ids.splice(insertAt, 0, dragRouteId);
    if (JSON.stringify(ids) !== JSON.stringify(routeDragIds)) setRouteDragIds(ids);
  };

  const dropRouteDrag = async (event) => {
    event.stopPropagation();
    const ids = routeDragIds;
    const unchanged = ids && (plan?.routes ?? []).every((route, index) => route.id === ids[index]);
    setDragRouteId(null);
    setRouteDragIds(null);
    if (!ids || unchanged) return;

    const byId = new Map((plan?.routes ?? []).map((route) => [route.id, route]));
    setPlan((previous) => ({
      ...previous,
      routes: ids.map((routeId) => byId.get(routeId)).filter(Boolean),
    }));
    try {
      await planService.reorderRoutes(id, ids);
      setError('');
      await fetchData();
    } catch (err) {
      setError(err.message);
      await fetchData();
    }
  };

  const moveRouteBy = async (routeId, direction) => {
    const routes = plan?.routes ?? [];
    const index = routes.findIndex((route) => route.id === routeId);
    const nextIndex = index + direction;
    if (index < 0 || nextIndex < 0 || nextIndex >= routes.length) return;
    const ids = routes.map((route) => route.id);
    [ids[index], ids[nextIndex]] = [ids[nextIndex], ids[index]];
    const byId = new Map(routes.map((route) => [route.id, route]));
    setPlan((previous) => ({
      ...previous,
      routes: ids.map((id) => byId.get(id)).filter(Boolean),
    }));
    try {
      await planService.reorderRoutes(id, ids);
      setError('');
      await fetchData();
    } catch (err) {
      setError(err.message);
      await fetchData();
    }
  };

  const startItemDrag = (route, item) => {
    setDrag({ id: item.id, routeId: route.id });
    setDragOrder({
      sourceRouteId: route.id,
      targetRouteId: route.id,
      itemId: item.id,
      sourceIds: route.items.map((entry) => entry.id),
      targetIds: route.items.map((entry) => entry.id),
    });
  };

  // Xác định vị trí chèn theo con trỏ nhưng đo bằng layout (offsetTop) để bỏ qua transform
  // đang chạy animation — tránh việc danh sách tự đảo qua đảo lại ("lắc").
  const dragItemsOver = (event, route) => {
    if (!drag || !dragOrder) return;
    event.preventDefault();
    const container = event.currentTarget;
    const pointerY = event.clientY - container.getBoundingClientRect().top;
    const others = Array.from(container.querySelectorAll('[data-route-item-id]'))
      .filter((node) => Number(node.dataset.routeItemId) !== drag.id);
    let insertAt = others.length;
    for (let index = 0; index < others.length; index += 1) {
      const node = others[index];
      if (pointerY < node.offsetTop + node.offsetHeight / 2) {
        insertAt = index;
        break;
      }
    }
    const targetIds = route.items.map((item) => item.id).filter((id) => id !== drag.id);
    targetIds.splice(insertAt, 0, drag.id);
    if (dragOrder.targetRouteId === route.id
      && JSON.stringify(dragOrder.targetIds) === JSON.stringify(targetIds)) return;

    const sourceIds = dragOrder.sourceRouteId === route.id
      ? targetIds
      : dragOrder.sourceIds.filter((id) => id !== drag.id);

    const nextTargetIds = dragOrder.sourceRouteId === route.id
      ? targetIds
      : targetIds;
    captureItemRects();
    setDragOrder({
      sourceRouteId: dragOrder.sourceRouteId,
      targetRouteId: route.id,
      itemId: dragOrder.itemId,
      sourceIds,
      targetIds: nextTargetIds,
    });
  };

  const dropItemDrag = async () => {
    const pending = dragOrder;
    if (!pending) return;
    setDrag(null);
    captureItemRects();
    const crossRoute = pending.sourceRouteId !== pending.targetRouteId;
    if (!crossRoute) {
      const current = (plan?.routes ?? []).find((route) => route.id === pending.sourceRouteId)?.items ?? [];
      const unchanged = current.length === pending.targetIds.length
        && current.every((item, index) => item.id === pending.targetIds[index]);
      if (unchanged) {
        setDragOrder(null);
        return;
      }
    }
    // Áp dụng thứ tự mới ngay để danh sách không nhảy về thứ tự cũ trước khi server phản hồi.
    setPlan((previous) => ({
      ...previous,
      routes: previous.routes.map((route) => {
        const byId = new Map(route.items.map((item) => [item.id, item]));
        if (crossRoute && route.id === pending.sourceRouteId) {
          return { ...route, items: pending.sourceIds.map((itemId) => byId.get(itemId)).filter(Boolean) };
        }
        if (route.id === pending.targetRouteId) {
          if (crossRoute) {
            const allById = new Map([
              ...previous.routes.flatMap((entry) => entry.items).map((item) => [item.id, item]),
            ]);
            return { ...route, items: pending.targetIds.map((itemId) => allById.get(itemId)).filter(Boolean) };
          }
          return { ...route, items: pending.targetIds.map((itemId) => byId.get(itemId)).filter(Boolean) };
        }
        return route;
      }),
    }));
    setDragOrder(null);
    try {
      if (crossRoute) {
        await planService.moveItem(pending.itemId, {
          route_id: pending.targetRouteId,
          source_ids: pending.sourceIds,
          target_ids: pending.targetIds,
        });
      } else {
        await planService.reorder(pending.sourceRouteId, pending.targetIds);
      }
      setError('');
      await fetchData();
    } catch (err) {
      setError(err.message);
      await fetchData();
    }
  };

  const moveItemWithinRoute = async (route, itemId, direction) => {
    const ids = route.items.map((item) => item.id);
    const index = ids.indexOf(itemId);
    const nextIndex = index + direction;
    if (index < 0 || nextIndex < 0 || nextIndex >= ids.length) return;
    [ids[index], ids[nextIndex]] = [ids[nextIndex], ids[index]];
    const byId = new Map(route.items.map((item) => [item.id, item]));
    setPlan((previous) => ({
      ...previous,
      routes: previous.routes.map((entry) => entry.id === route.id
        ? { ...entry, items: ids.map((id) => byId.get(id)).filter(Boolean) }
        : entry),
    }));
    try {
      await planService.reorder(route.id, ids);
      setError('');
      await fetchData();
    } catch (err) {
      setError(err.message);
      await fetchData();
    }
  };

  const endItemDrag = () => {
    setDrag(null);
    if (!dragOrder) return;
    captureItemRects();
    setDragOrder(null);
  };

  const toggleVisibility = () => run(() => planService.setVisibility(id, plan.visibility === 'public' ? 'private' : 'public'));
  const removePlan = () => run(async () => { await planService.remove(id); navigate('/my-plans'); });
  const changePhoto = async (event) => {
    const file = event.target.files?.[0];
    try {
      validatePhoto(file);
      await run(() => planService.uploadPhoto(id, file));
    } catch (err) {
      setError(err.message);
    } finally {
      event.target.value = '';
    }
  };

  const requireLogin = () => navigate('/login', { state: { from: { pathname: location.pathname } } });
  const toggleSocial = async (kind) => {
    if (!isAuthenticated) return requireLogin();
    const stateKey = kind === 'like' ? 'liked' : 'saved';
    const enabled = !plan.interaction_state?.[stateKey];
    setBusyAction(kind);
    try {
      const request = kind === 'like'
        ? (enabled ? planService.like : planService.unlike)
        : (enabled ? planService.save : planService.unsave);
      const result = await request(id);
      setPlan((current) => ({
        ...current,
        interactions: result.interactions,
        interaction_state: { ...current.interaction_state, [stateKey]: result[stateKey] },
      }));
      setError('');
    } catch (err) {
      setError(err.message);
    } finally {
      setBusyAction('');
    }
  };
  const sharePlan = async () => {
    setBusyAction('share');
    try {
      const url = window.location.href;
      if (navigator.share) {
        await navigator.share({ title: plan.title, text: plan.description || '', url });
      } else {
        await navigator.clipboard.writeText(url);
      }
      const result = await planService.share(id);
      setPlan((current) => ({
        ...current,
        interactions: { ...current.interactions, shares: result.shares },
      }));
      setNotice(navigator.share ? 'Đã chia sẻ plan.' : 'Đã sao chép liên kết plan.');
      setError('');
    } catch (err) {
      if (err.name !== 'AbortError') setError(err.message || 'Không thể chia sẻ plan.');
    } finally {
      setBusyAction('');
    }
  };
  const copyPlan = async () => {
    if (!isAuthenticated) return requireLogin();
    setBusyAction('copy');
    try {
      const result = await planService.copy(id);
      navigate(`/plans/${result.plan_id}`);
    } catch (err) {
      setError(err.message);
      setBusyAction('');
    }
  };
  const closeUpgrade = () => {
    setUpgrading(false);
    setUpgradeError('');
    setUpgradeNotice('');
  };
  const goToBuyCreditsForUpgrade = () => {
    const target = `/plans/${id}?upgrade=1`;
    navigate(`/premium?returnTo=${encodeURIComponent(target)}`);
  };
  const upgradePlan = async () => {
    if (upgradingRef.current || busyAction === 'upgrade') return;
    if (credits !== undefined && credits < 1) {
      setUpgradeNotice('');
      setUpgradeError('Bạn không còn lượt Premium. Vui lòng mua thêm lượt rồi quay lại nâng cấp.');
      return;
    }

    upgradingRef.current = true;
    setBusyAction('upgrade');
    setUpgradeError('');
    try {
      const result = await planService.upgrade(id);
      const nextBalance = typeof result?.balance === 'number' ? result.balance : null;
      const distance = result?.distance_summary;
      const parts = [
        nextBalance !== null
          ? `Đã nâng cấp plan lên Premium (trừ 1 lượt, còn ${nextBalance} lượt).`
          : 'Đã nâng cấp plan lên Premium và trừ 1 lượt.',
      ];
      if (distance?.has_error) {
        parts.push('Chưa tính được quãng đường cho một số route, bạn có thể tính lại sau.');
      }
      setNotice(parts.join(' '));
      setError('');
      setUpgradeNotice('');
      setUpgrading(false);
      await fetchCurrentUser();
      await fetchData();
    } catch (err) {
      if (err?.code === 'NO_CREDITS') {
        fetchCurrentUser();
        setUpgradeNotice('');
        setUpgradeError('Bạn không còn lượt Premium. Vui lòng mua thêm lượt rồi quay lại nâng cấp.');
        return;
      }
      if (err?.code === 'ALREADY_PREMIUM') {
        setUpgrading(false);
        setUpgradeError('');
        setUpgradeNotice('');
        setNotice('Plan đã là Premium.');
        await Promise.all([fetchCurrentUser(), fetchData()]);
        return;
      }
      setUpgradeError(err.message || 'Không thể nâng cấp plan lúc này. Vui lòng thử lại.');
    } finally {
      upgradingRef.current = false;
      setBusyAction('');
    }
  };
  const startUpgrade = () => {
    setUpgradeError('');
    setUpgradeNotice('');
    setError('');
    setUpgrading(true);
    if (isAuthenticated) fetchCurrentUser();
  };
  const leaveThisPlan = async () => {
    setBusyAction('leave-plan');
    try {
      await planService.leave(id);
      navigate('/my-plans');
    } catch (err) {
      setError(err.message);
      setBusyAction('');
    }
  };
  const updateCommentCount = (delta) => setPlan((current) => ({
    ...current,
    interactions: { ...current.interactions, comments: Math.max(0, current.interactions.comments + delta) },
  }));

  if (loading) return <div className="page-shell"><LoadingStatus label="Đang tải plan..." /></div>;
  if (error && !plan) return <div className="page-shell"><div className="inline-error">{error}</div></div>;
  if (!plan) return null;

  const apiOrigin = API_ORIGIN;
  const photoSrc = plan.plan_photo_url
    ? (plan.plan_photo_url.startsWith('/') ? apiOrigin + plan.plan_photo_url : plan.plan_photo_url)
    : '';
  const ownerName = plan.owner?.name || plan.owner?.username || 'Người tạo plan';
  const copiedFromOwnerName = plan.copied_from_owner?.name || plan.copied_from_owner?.username;
  const ownerAvatar = plan.owner?.avatar_url
    ? (plan.owner.avatar_url.startsWith('/') ? apiOrigin + plan.owner.avatar_url : plan.owner.avatar_url)
    : '';
  const credits = user?.stats?.premium_credits;
  const isOutOfCredits = credits !== undefined && credits < 1;
  const isPremiumPlan = (plan.plan_tier ?? 'standard') === 'premium';
  const canUpgrade = plan.can_edit
    && !isPremiumPlan
    && (plan.status ?? 'active') === 'active';
  const totalItemsCount = (plan.routes ?? []).reduce((sum, route) => sum + (route.items?.length ?? 0), 0);

  const retryRouteDistance = async (routeId) => {
    setBusyAction(`recalc-${routeId}`);
    try {
      const result = await planService.recalculateRouteDistance(routeId);
      setError('');
      if (result?.has_error) {
        setNotice('Vẫn chưa tính được quãng đường cho một số địa điểm. Vui lòng thử lại sau.');
      } else {
        setNotice('Đã tính lại quãng đường và thời gian di chuyển.');
      }
      await fetchData();
    } catch (err) {
      setError(err.message || 'Không thể tính lại quãng đường lúc này.');
    } finally {
      setBusyAction('');
    }
  };
  const categoryTotals = (cost?.items ?? []).reduce((totals, item) => {
    totals[item.category] = (totals[item.category] || 0) + Number(item.estimated_cost || 0);
    return totals;
  }, {});
  const activeMemberCount = Math.max(1, Number(plan.active_member_count) || 1);
  const syncPlanAfterExpenseChange = () => {
    planService.detail(id).then(setPlan).catch(() => {});
  };
  const budgetTabSwitcher = (
    <div className="segmented-control" role="tablist" aria-label="Chế độ xem chi phí">
      <button
        type="button" role="tab" aria-selected={budgetTab === 'estimated'}
        className={budgetTab === 'estimated' ? 'is-active' : ''}
        onClick={() => setBudgetTab('estimated')}
      >
        Dự tính
      </button>
      <button
        type="button" role="tab" aria-selected={budgetTab === 'actual'}
        className={budgetTab === 'actual' ? 'is-active' : ''}
        onClick={() => setBudgetTab('actual')}
      >
        Thực tế
      </button>
    </div>
  );

  return (
    <div className="page-shell detail-page plan-view">
      <button type="button" className="back-link" onClick={() => navigate(-1)}>
        <Icon name="back" size={18} /> Quay lại
      </button>
      {error && <div className="inline-error">{error}</div>}
      {notice && <div className="inline-success" role="status">{notice}</div>}

      <section className="plan-hero">
        <div className="plan-cover">
          {photoSrc
            ? <img src={photoSrc} alt={`Ảnh bìa plan ${plan.title}`} onError={(e) => { e.currentTarget.style.display = 'none'; }} />
            : <div className="plan-cover-fallback"><Icon name="compass" size={38} /><span>{plan.destination || plan.destination_name || 'Cùng Đi'}</span></div>}
          {plan.can_edit && (
            <label className="plan-cover-edit">
              <Icon name="image" size={16} /> Đổi ảnh bìa
              <input type="file" accept={PHOTO_ACCEPT} onChange={changePhoto} aria-label="Đổi ảnh bìa plan" />
            </label>
          )}
        </div>

        <div className="plan-hero-content">
          <div className="badge-row">
            <span className="badge badge-teal"><Icon name="pin" size={14} /> {plan.destination || plan.destination_name || 'Chưa chọn điểm đến'}</span>
            {(plan.destination_cities?.length ?? 0) > 1 && (
              <span className="badge badge-teal">{plan.destination_cities.map(cityLabel).join(' · ')}</span>
            )}
            {(plan.plan_tier ?? 'standard') === 'premium' && (
              <span className="badge badge-public">
                <Icon name="premium" size={14} /> {PLAN_TIER_LABELS.premium}
              </span>
            )}
            <span className={`badge ${plan.visibility === 'public' ? 'badge-public' : ''}`}>
              <Icon name={plan.visibility === 'public' ? 'globe' : 'lock'} size={14} />
              {VISIBILITY_LABELS[plan.visibility]}
            </span>
          </div>
          <div className="plan-title-row">
            <h1>{plan.title}</h1>
            {plan.can_edit && (
              <PlanQuickPanels plan={plan} onReload={fetchData} setError={setError} />
            )}
          </div>
          <p className="plan-description">{plan.description || 'Chưa có mô tả cho plan này.'}</p>
          <div className="plan-owner">
            {ownerAvatar
              ? <img src={ownerAvatar} alt="" />
              : <span className="plan-owner-fallback" aria-hidden="true">{ownerName.slice(0, 1).toUpperCase()}</span>}
            <span>Tạo bởi <strong>{ownerName}</strong></span>
            <AchievementStars stars={plan.owner?.achievement_stars} />
            <span className="plan-date"><Icon name="calendar" size={15} /> {plan.start_date || 'Chưa chọn ngày'}{plan.end_date ? ` – ${plan.end_date}` : ''}</span>
            {copiedFromOwnerName && (
              <span>Sao chép plan từ <strong>{copiedFromOwnerName}</strong></span>
            )}
          </div>

          {plan.visibility === 'public' && (
            <div className="plan-engagement" aria-label="Tương tác với plan">
              <button type="button" className={`btn btn-engagement ${plan.interaction_state?.liked ? 'is-selected' : ''}`} onClick={() => toggleSocial('like')} disabled={busyAction === 'like'} aria-pressed={!!plan.interaction_state?.liked}>
                <Icon name="heart" size={17} /> Thích <strong>{plan.interactions.likes}</strong>
              </button>
              <button type="button" className={`btn btn-engagement ${plan.interaction_state?.saved ? 'is-selected' : ''}`} onClick={() => toggleSocial('save')} disabled={busyAction === 'save'} aria-pressed={!!plan.interaction_state?.saved}>
                <Icon name="bookmark" size={17} /> Lưu <strong>{plan.interactions.saves}</strong>
              </button>
              <button type="button" className="btn btn-engagement" onClick={sharePlan} disabled={busyAction === 'share'}>
                <Icon name="share" size={17} /> Chia sẻ <strong>{plan.interactions.shares}</strong>
              </button>
              <button type="button" className="btn btn-primary plan-copy-button" onClick={copyPlan} disabled={busyAction === 'copy'}>
                {busyAction === 'copy' ? 'Đang sao chép...' : 'Sao chép plan này'}
              </button>
              {canUpgrade && (
                <button type="button" className="btn plan-upgrade-button" onClick={startUpgrade} disabled={busyAction === 'upgrade'}>
                  <Icon name="premium" size={16} /> Nâng cấp Premium
                </button>
              )}
            </div>
          )}

          {plan.can_edit && (
            <div className="detail-actions plan-owner-actions">
              <button type="button" className="btn btn-sm btn-ghost" onClick={() => setEditingPlan(true)}><Icon name="edit" size={16} /> Sửa plan</button>
              {canUpgrade && plan.visibility !== 'public' && (
                <button type="button" className="btn btn-sm plan-upgrade-button" onClick={startUpgrade} disabled={busyAction === 'upgrade'}>
                  <Icon name="premium" size={16} /> Nâng cấp Premium
                </button>
              )}
              <button type="button" className="btn btn-sm btn-ghost" onClick={toggleVisibility}>
                <Icon name={plan.visibility === 'public' ? 'lock' : 'globe'} size={16} />
                Chuyển {plan.visibility === 'public' ? 'riêng tư' : 'công khai'}
              </button>
              <button type="button" className="btn btn-sm btn-danger-ghost" onClick={() => setDeleting({ type: 'plan' })}><Icon name="trash" size={16} /> Xóa</button>
            </div>
          )}
          {!plan.can_edit && plan.my_membership?.status === 'active' && (
            <div className="detail-actions plan-owner-actions">
              <button type="button" className="btn btn-sm btn-danger-ghost" onClick={() => setConfirmLeave(true)}>
                <Icon name="logout" size={16} /> Rời plan
              </button>
            </div>
          )}
        </div>
      </section>

      <section className="plan-overview" aria-label="Thông tin tóm tắt">
        <article><span>Điểm đến</span><strong>{plan.destination_cities?.length
          ? plan.destination_cities.map(cityLabel).join(' · ')
          : (plan.destination || plan.destination_name || 'Chưa cập nhật')}</strong></article>
        <article><span>Loại hình</span><strong>{PLAN_TYPE_LABELS[plan.type] || plan.type}</strong></article>
        <article><span>Dự tính mỗi người</span><strong>{formatVnd(cost?.estimated_total_cost ?? plan.estimated_total_cost ?? 0)}</strong></article>
      </section>

      <section className="detail-section">
        <div className="plan-section-heading">
          <div><span className="section-eyebrow">LỊCH TRÌNH</span><h2>Khám phá từng ngày</h2></div>
          {plan.can_edit && <p className="page-hint">Trên máy tính có thể kéo thả route/địa điểm. Trên điện thoại dùng nút mũi tên hoặc mục “Chuyển sang route”.</p>}
        </div>
        <div className="route-grid" onDragOver={dragRouteOver} onDrop={dropRouteDrag}>
          {plan.routes.map((route) => {
            const hasMissingDistance = isPremiumPlan && route.items.length > 1 && route.items.slice(1).some(
              (i) => i.distance_from_prev_m === null || i.distance_from_prev_m === undefined,
            );
            const recalcBusy = busyAction === `recalc-${route.id}`;
            const orderedItems = orderedItemsFor(route);

            return (
              <article
                key={route.id}
                className={`route-card ${dragRouteId === route.id ? 'is-route-dragging' : ''}`}
                draggable={plan.can_edit}
                onDragStart={(event) => startRouteDrag(event, route)}
                onDragEnd={() => { setDragRouteId(null); setRouteDragIds(null); }}
              >
                <div className="route-head">
                  <div className="route-head-text">
                    <h3 className="route-title">{routeCardTitle(route)}</h3>
                    <p className="route-subtitle">{orderedItems.length} điểm</p>
                  </div>
                  {plan.can_edit && (
                    <span className="route-tools">
                      <button type="button" className="icon-button" aria-label="Di chuyển route lên" onClick={() => moveRouteBy(route.id, -1)}><Icon name="up" size={16} /></button>
                      <button type="button" className="icon-button" aria-label="Di chuyển route xuống" onClick={() => moveRouteBy(route.id, 1)}><Icon name="down" size={16} /></button>
                      <button type="button" className="icon-button" aria-label="Sửa route" onClick={() => setEditingRoute(route)}><Icon name="edit" size={17} /></button>
                      <button type="button" className="icon-button" aria-label="Xóa route" onClick={() => setDeleting({ type: 'route', id: route.id })}><Icon name="trash" size={17} /></button>
                    </span>
                  )}
                </div>

                {hasMissingDistance && plan.can_edit && (
                  <div className="route-alert" role="status">
                    <span><Icon name="compass" size={13} /> Chưa tính được quãng đường một số chặng.</span>
                    <button type="button" onClick={() => retryRouteDistance(route.id)} disabled={recalcBusy}>
                      {recalcBusy ? 'Đang tính...' : 'Tính lại'}
                    </button>
                  </div>
                )}

                <div
                  className="route-items"
                  onDragOver={(event) => dragItemsOver(event, route)}
                  onDrop={dropItemDrag}
                >
                  {orderedItems.length === 0 && <p className="route-empty">Chưa có địa điểm</p>}
                  {orderedItems.map((item, index) => {
                    const isFirst = index === 0;
                    const hasDistance = item.distance_from_prev_m !== null && item.distance_from_prev_m !== undefined
                      && item.duration_from_prev_min !== null && item.duration_from_prev_min !== undefined;
                    const travelModePhrase = TRAVEL_MODE_PHRASES[item.travel_mode]
                      || (TRAVEL_MODE_LABELS[item.travel_mode] || '').toLowerCase();
                    const isPublicLocation = item.is_public_location === true
                      || item.is_public_location === 1
                      || item.is_public_location === '1';
                    const itemCard = (
                      <>
                        <div className="route-item-cover" aria-hidden="true">
                          <span>{CATEGORY_LABELS[item.category] || item.category}</span>
                        </div>
                        <div className="route-item-body">
                          <div className="route-item-text">
                            {isPublicLocation ? (
                              <Link
                                className="route-location-name-link"
                                to={`/locations/${item.location_id}`}
                                title={`Xem địa điểm công khai: ${item.location_name}`}
                              >
                                <strong title={item.location_name}>{item.location_name}</strong>
                              </Link>
                            ) : (
                              <strong title={item.location_name}>{item.location_name}</strong>
                            )}
                            {isFirst ? (
                              <span className="route-item-line">Điểm xuất phát của route</span>
                            ) : isPremiumPlan && (
                              hasDistance ? (
                                <>
                                  <span className="route-item-line">{formatDistanceMeters(item.distance_from_prev_m)} từ điểm trước</span>
                                  <span className="route-item-line">
                                    {formatDurationMinutes(item.duration_from_prev_min)} đi {travelModePhrase}
                                  </span>
                                </>
                              ) : (
                                <span className="route-item-line is-missing">Chưa tính quãng đường</span>
                              )
                            )}
                            <span className="route-item-cost">Dự tính: {formatVnd(item.estimated_cost)}/người</span>
                          </div>
                          {plan.can_edit && (
                            <div className="route-item-tools">
                              <div className="route-item-move-tools">
                                <button type="button" className="icon-button" aria-label="Di chuyển địa điểm lên" onClick={() => moveItemWithinRoute(route, item.id, -1)}><Icon name="up" size={15} /></button>
                                <button type="button" className="icon-button" aria-label="Di chuyển địa điểm xuống" onClick={() => moveItemWithinRoute(route, item.id, 1)}><Icon name="down" size={15} /></button>
                              </div>
                              <div className="route-item-action-tools">
                                <button type="button" className="icon-button" aria-label="Sửa địa điểm" onClick={() => setEditingItem(item)}><Icon name="edit" size={16} /></button>
                                <button type="button" className="icon-button" aria-label="Xóa địa điểm" onClick={() => setDeleting({ type: 'item', id: item.id })}><Icon name="trash" size={16} /></button>
                              </div>
                            </div>
                          )}
                        </div>
                      </>
                    );

                    return (
                      <div
                        key={item.id}
                        data-route-item-id={item.id}
                        className={`route-item ${isFirst ? 'is-start' : ''} ${drag?.id === item.id ? 'is-dragging' : ''}`}
                        data-category={item.category}
                        draggable={plan.can_edit}
                        onDragStart={(event) => {
                          event.stopPropagation();
                          startItemDrag(route, item);
                        }}
                        onDragEnd={endItemDrag}
                      >
                        {itemCard}
                      </div>
                    );
                  })}
                </div>
                {plan.can_edit && (
                  <button type="button" className="route-add" onClick={() => setPickerRoute(route)}>
                    <Icon name="plus" size={16} /> Thêm địa điểm
                  </button>
                )}
              </article>
            );
          })}
          {plan.can_edit && (
            <button type="button" className="route-add-card" onClick={() => run(() => planService.addRoute(id, {}))}>
              <Icon name="plus" size={20} /> Thêm route
            </button>
          )}
        </div>
        {plan.routes.length === 0 && <EmptyState title="Chưa có route" message="Thêm route để bắt đầu lịch trình." />}
      </section>

      {isPremiumPlan && plan.can_edit && (
        <TravelPlanAssistant key={id} planId={id} planTitle={plan.title} />
      )}

      <section className="detail-section" id="plan-cost">
        <div className="plan-section-heading plan-budget-heading">
          <h2>Bảng chi phí</h2>
        </div>

        <div className="plan-budget-card">
          {budgetTab === 'estimated' ? (
            <>
              <div className="budget-card-toolbar">
                {budgetTabSwitcher}
                <p className="page-hint budget-hint">
                  Số liệu lấy từ chi phí dự tính khi thêm địa điểm. Muốn thay đổi, sửa mục “Chi phí dự tính” của địa điểm.
                </p>
              </div>
              <div className="cost-table-wrap">
                <table className="cost-table">
                  <thead><tr><th>STT</th><th>Địa điểm</th><th>Mục</th><th>Cả nhóm</th><th>Mỗi người</th></tr></thead>
                  <tbody>
                    {(cost?.items ?? []).length === 0 && <tr><td colSpan={5} className="cost-empty">Chưa có địa điểm nào.</td></tr>}
                    {(cost?.items ?? []).map((item, index) => (
                      <tr key={item.id}>
                        <td>{index + 1}</td>
                        <td>{item.location_name}</td>
                        <td>
                          {(item.categories?.length ? item.categories : [item.category])
                            .map((category) => CATEGORY_LABELS[category] || category)
                            .join(', ')}
                        </td>
                        <td><strong>{formatVnd((item.estimated_cost ?? 0) * activeMemberCount)}</strong></td>
                        <td><strong>{formatVnd(item.estimated_cost ?? 0)}</strong></td>
                      </tr>
                    ))}
                  </tbody>
                  <tfoot>
                    <tr>
                      <td colSpan={3}>Tổng dự tính</td>
                      <td><strong>{formatVnd((cost?.estimated_total_cost ?? 0) * activeMemberCount)}</strong></td>
                      <td><strong>{formatVnd(cost?.estimated_total_cost ?? 0)}</strong></td>
                    </tr>
                  </tfoot>
                </table>
              </div>
              <div className="cost-category-summary">
                {CATEGORIES.filter((category) => categoryTotals[category] > 0).map((category) => (
                  <article key={category}><span>{CATEGORY_LABELS[category]}</span><strong>{formatVnd(categoryTotals[category])}</strong></article>
                ))}
              </div>
            </>
          ) : plan.can_view_actual_cost ? (
            <ActualExpenseSection
              planId={id}
              reloadKey={expenseVersion}
              onChanged={syncPlanAfterExpenseChange}
              tabSwitcher={budgetTabSwitcher}
            />
          ) : (
            <>
              <div className="budget-card-toolbar">{budgetTabSwitcher}</div>
              <p className="plan-cost-note">Chi phí thực tế chỉ hiển thị cho trưởng nhóm và thành viên của plan Premium.</p>
            </>
          )}
        </div>
      </section>

      {plan.visibility === 'public'
        ? <PlanComments planId={id} isAuthenticated={isAuthenticated} currentPath={location.pathname} count={plan.interactions.comments} onCountChange={updateCommentCount} />
        : <section className="plan-private-note"><Icon name="lock" size={18} /> Tương tác cộng đồng và bình luận được ẩn khi plan ở chế độ riêng tư.</section>}

      {pickerRoute && (
        <LocationPicker
          route={pickerRoute}
          plan={plan}
          onClose={() => setPickerRoute(null)}
          onAdded={(result) => {
            setPickerRoute(null);
            const messages = ['Đã thêm địa điểm vào lịch trình.'];
            if (result?.city_assignment) {
              messages.push(`Đã nhận diện thành phố ${cityLabel(result.city_assignment)} để tìm kiếm plan.`);
            } else {
              messages.push('Không tìm thấy thành phố trong bán kính 50 km; địa điểm vẫn được lưu nhưng không dùng làm bộ lọc thành phố.');
            }
            if (result?.route_warning) {
              messages.push(`Cảnh báo tuyến: ${result.route_warning.from_city} xa điểm đến ${result.route_warning.destination} hơn điểm đầu ${result.route_warning.first_city}.`);
            } else if (result?.route_warning_unavailable) {
              messages.push('Không thể kiểm tra cảnh báo tuyến bằng OSRM; địa điểm vẫn đã được lưu.');
            }
            setNotice(messages.join(' '));
            fetchData();
          }}
          setError={setError}
        />
      )}
      {editingItem && (
        <ItemEditor
          item={editingItem}
          routes={plan.routes}
          memberCount={plan.active_member_count ?? 1}
          onClose={() => setEditingItem(null)}
          onSaved={() => { setEditingItem(null); fetchData(); }}
          setError={setError}
        />
      )}
      {editingRoute && (
        <RouteEditor route={editingRoute} onClose={() => setEditingRoute(null)} onSaved={() => { setEditingRoute(null); fetchData(); }} setError={setError} />
      )}
      {editingPlan && (
        <PlanEditor plan={plan} onClose={() => setEditingPlan(false)} onSaved={() => { setEditingPlan(false); fetchData(); }} setError={setError} />
      )}
      {deleting && (
        <Modal title="Xác nhận xóa" onClose={() => setDeleting(null)}>
          <p>Bạn có chắc muốn xóa {deleting.type === 'plan' ? 'plan này' : deleting.type === 'route' ? 'route này' : 'địa điểm này'}?</p>
          <div className="modal-actions">
            <button type="button" className="btn btn-ghost" onClick={() => setDeleting(null)}>Hủy</button>
            <button type="button" className="btn btn-danger" onClick={() => run(async () => {
              if (deleting.type === 'plan') return removePlan();
              if (deleting.type === 'route') {
                await planService.removeRoute(deleting.id);
              } else {
                const res = await planService.removeItem(deleting.id);
                if (res?.distance?.has_error) {
                  setNotice('Đã xóa địa điểm nhưng chưa tính được quãng đường cho một số chặng. Bạn có thể bấm Tính lại.');
                }
              }
              setDeleting(null);
            })}>Xóa</button>
          </div>
        </Modal>
      )}
      {upgrading && canUpgrade && (
        <Modal title="Nâng cấp plan lên Premium" onClose={closeUpgrade}>
          {upgradeNotice && <div className="inline-success" role="status">{upgradeNotice}</div>}
          {upgradeError && <div className="inline-error" role="alert">{upgradeError}</div>}

          <p>
            Plan <strong>{plan.title}</strong> sẽ được nâng cấp từ Standard lên Premium và trừ <strong>1 lượt</strong>.
          </p>

          <div className="plan-upgrade-preserve">
            <span>Giữ nguyên toàn bộ dữ liệu hiện có:</span>
            <strong>
              {(plan.routes ?? []).length} route · {totalItemsCount} địa điểm · thành viên, ID &amp; mã mời không đổi
            </strong>
          </div>

          <ul className="plan-upgrade-benefits">
            <li><Icon name="check" size={15} /> Tự tính quãng đường và thời gian di chuyển giữa các điểm liền kề.</li>
            <li><Icon name="check" size={15} /> Theo dõi chi phí thực tế, bảng chia tiền và trạng thái đóng tiền cho mọi thành viên active.</li>
            <li>
              <Icon name="check" size={15} /> Trợ lý AI trong plan: 40 tin nhắn/plan, tối đa 15 tin/ngày
              {Number(plan.ai_messages_used || 0) > 0 ? ` (đã dùng ${plan.ai_messages_used} tin, còn ${Math.max(0, 40 - Number(plan.ai_messages_used))} tin).` : '.'}
            </li>
            <li><Icon name="check" size={15} /> Plan Premium dùng vĩnh viễn; mọi thành viên trong nhóm đều hưởng quyền lợi mà không cần mua lượt.</li>
          </ul>

          <div className="plan-upgrade-balance">
            <div>
              <span>Số lượt hiện có</span>
              <strong>{credits !== undefined ? `${credits} lượt` : 'Đang tải…'}</strong>
            </div>
            {credits !== undefined && credits >= 1 && (
              <div>
                <span>Sau khi nâng cấp</span>
                <strong>{credits - 1} lượt</strong>
              </div>
            )}
          </div>

          <p className="plan-upgrade-note">
            Lưu ý: Nâng cấp là thao tác một chiều (không hạ cấp về Standard) và không hoàn lượt khi trưởng nhóm tự xóa plan.
          </p>

          {isOutOfCredits && (
            <div className="plan-upgrade-empty" role="alert">
              <strong>Bạn không còn lượt Premium</strong>
              <p>
                Mua thêm lượt để nâng cấp plan này. Sau khi mua xong, bạn sẽ tự động quay lại đúng màn xác nhận nâng cấp.
              </p>
            </div>
          )}

          <div className="modal-actions">
            <button type="button" className="btn btn-ghost" onClick={closeUpgrade}>Hủy</button>
            {isOutOfCredits ? (
              <button type="button" className="btn btn-primary" onClick={goToBuyCreditsForUpgrade}>
                <Icon name="premium" size={15} /> Mua lượt
              </button>
            ) : (
              <button
                type="button"
                className="btn plan-upgrade-confirm"
                disabled={busyAction === 'upgrade' || credits === undefined}
                onClick={upgradePlan}
              >
                {busyAction === 'upgrade' ? 'Đang nâng cấp...' : 'Xác nhận nâng cấp (1 lượt)'}
              </button>
            )}
          </div>
        </Modal>
      )}
      {confirmLeave && (
        <Modal
          title={plan.my_membership?.has_unsettled_costs ? 'Phát hiện bạn chưa tất toán' : 'Rời plan'}
          onClose={() => setConfirmLeave(false)}
        >
          <p>
            {plan.my_membership?.has_unsettled_costs
              ? <>Bạn chưa tất toán các khoản chi phí trong plan <strong>{plan.title}</strong>, có chắc muốn rời plan?</>
              : <>Bạn sẽ không còn xem được nội dung riêng tư của plan <strong>{plan.title}</strong> sau khi rời.</>}
          </p>
          {plan.my_membership?.has_unsettled_costs && (
            <p className="plan-cost-warning">
              Plan Premium còn khoản chi phí chưa tất toán. Nếu đã phát sinh giao dịch, dữ liệu chi phí sẽ được giữ lại để đối chiếu.
            </p>
          )}
          <div className="modal-actions">
            <button type="button" className="btn btn-ghost" onClick={() => setConfirmLeave(false)}>Ở lại</button>
            <button
              type="button"
              className="btn btn-danger"
              disabled={busyAction === 'leave-plan'}
              onClick={leaveThisPlan}
            >
              {busyAction === 'leave-plan' ? 'Đang rời...' : 'Rời plan'}
            </button>
          </div>
        </Modal>
      )}
    </div>
  );
}

function PlanComments({ planId, isAuthenticated, currentPath, count, onCountChange }) {
  const [page, setPage] = useState(1);
  const [data, setData] = useState({ comments: [], pagination: { pages: 0, total: 0 } });
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [content, setContent] = useState('');
  const [replyingTo, setReplyingTo] = useState(null);
  const [replyContent, setReplyContent] = useState('');
  const [reporting, setReporting] = useState(null);
  const [reportReason, setReportReason] = useState('spam');
  const [reportDescription, setReportDescription] = useState('');

  const load = useCallback(async (targetPage = page) => {
    try {
      const result = await planService.comments(planId, targetPage);
      if (targetPage > 1 && targetPage > result.pagination.pages) {
        setData(result);
        setPage(Math.max(1, result.pagination.pages));
        return;
      }
      setData(result);
      setError('');
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, [page, planId]);

  useEffect(() => {
    let active = true;
    const fetchComments = async () => {
      try {
        const result = await planService.comments(planId, page);
        if (!active) return;
        if (page > 1 && page > result.pagination.pages) {
          setData(result);
          setPage(Math.max(1, result.pagination.pages));
          return;
        }
        setData(result);
        setError('');
      } catch (err) {
        if (active) setError(err.message);
      } finally {
        if (active) setLoading(false);
      }
    };
    fetchComments();
    return () => { active = false; };
  }, [page, planId]);

  const submitComment = async (event, parentId = null) => {
    event.preventDefault();
    const text = parentId === null ? content.trim() : replyContent.trim();
    if (!text || text.length > 2000) return;
    setBusy(true);
    try {
      await planService.createComment(planId, { content: text, parent_comment_id: parentId });
      setContent('');
      setReplyContent('');
      setReplyingTo(null);
      setNotice('Bình luận đã được đăng.');
      onCountChange(1);
      setPage(1);
      setLoading(true);
      await load(1);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  const deleteComment = async (comment) => {
    if (!window.confirm('Bạn muốn xóa bình luận này?')) return;
    setBusy(true);
    try {
      await planService.deleteComment(comment.id);
      setNotice('Đã xóa bình luận.');
      onCountChange(-1);
      setLoading(true);
      await load();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  const submitReport = async (event) => {
    event.preventDefault();
    setBusy(true);
    try {
      await planService.reportComment(reporting.id, { reason: reportReason, description: reportDescription.trim() });
      setNotice('Báo cáo đã được gửi để kiểm duyệt.');
      setReporting(null);
      setReportDescription('');
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  const pageCount = data.pagination.pages || 1;
  return (
    <section className="detail-section plan-comments">
      <div className="plan-section-heading">
        <div><span className="section-eyebrow">CỘNG ĐỒNG</span><h2>Bình luận ({count})</h2></div>
        <span className="page-hint">Mỗi trang hiển thị tối đa 10 bình luận</span>
      </div>

      {notice && <div className="inline-success" role="status">{notice}</div>}
      {error && <div className="inline-error" role="alert">{error}</div>}
      {isAuthenticated ? (
        <form className="comment-composer" onSubmit={(event) => submitComment(event)}>
          <label htmlFor="plan-comment">Chia sẻ cảm nhận hoặc góp ý về lịch trình</label>
          <textarea id="plan-comment" value={content} maxLength={2000} onChange={(event) => setContent(event.target.value)} placeholder="Viết bình luận của bạn..." />
          <div className="comment-composer-footer">
            <small>{content.length}/2.000</small>
            <button type="submit" className="btn btn-primary" disabled={busy || !content.trim()}>
              <Icon name="comment" size={16} /> {busy ? 'Đang gửi...' : 'Đăng bình luận'}
            </button>
          </div>
        </form>
      ) : (
        <div className="comment-login-prompt">
          <span>Đăng nhập để bình luận hoặc trả lời.</span>
          <Link className="btn btn-primary btn-sm" to="/login" state={{ from: { pathname: currentPath } }}>Đăng nhập</Link>
        </div>
      )}

      {loading ? <LoadingStatus label="Đang tải bình luận..." /> : (
        <>
          {data.comments.length === 0
            ? <EmptyState title="Chưa có bình luận" message="Hãy là người đầu tiên chia sẻ cảm nhận về plan này." />
            : <div className="comment-list">
              {data.comments.map((comment) => (
                <article className="plan-comment" key={comment.id}>
                  <UserAvatar className="comment-avatar" name={comment.author_name} src={comment.avatar_url} />
                  <div className="comment-content">
                    <div className="comment-author-row">
                      <strong>{comment.author_name}</strong>
                      <AchievementStars stars={comment.achievement_stars} />
                      <time>{comment.created_at?.slice(0, 16).replace('T', ' ')}</time>
                    </div>
                    <p className={comment.is_deleted ? 'comment-deleted' : ''}>{comment.content}</p>
                    {!comment.is_deleted && (
                      <div className="comment-tools">
                        {isAuthenticated && <button type="button" onClick={() => { setReplyingTo(replyingTo === comment.id ? null : comment.id); setReplyContent(''); }}>Trả lời</button>}
                        {isAuthenticated && !comment.is_own && <button type="button" onClick={() => { setReporting(comment); setReportReason('spam'); }}>Báo cáo</button>}
                        {comment.is_own && <button type="button" onClick={() => deleteComment(comment)} disabled={busy}>Xóa</button>}
                      </div>
                    )}
                    {replyingTo === comment.id && isAuthenticated && (
                      <form className="comment-reply-form" onSubmit={(event) => submitComment(event, comment.id)}>
                        <label htmlFor={`reply-${comment.id}`}>Trả lời {comment.author_name}</label>
                        <textarea id={`reply-${comment.id}`} value={replyContent} maxLength={2000} onChange={(event) => setReplyContent(event.target.value)} />
                        <div className="comment-composer-footer">
                          <small>{replyContent.length}/2.000</small>
                          <button type="submit" className="btn btn-primary btn-sm" disabled={busy || !replyContent.trim()}>Gửi trả lời</button>
                        </div>
                      </form>
                    )}
                    {comment.replies.length > 0 && (
                      <div className="comment-replies">
                        {comment.replies.map((reply) => (
                          <div className="plan-comment comment-reply" key={reply.id}>
                            <UserAvatar className="comment-avatar" name={reply.author_name} src={reply.avatar_url} />
                            <div className="comment-content">
                              <div className="comment-author-row"><strong>{reply.author_name}</strong><AchievementStars stars={reply.achievement_stars} /><time>{reply.created_at?.slice(0, 16).replace('T', ' ')}</time></div>
                              <p>{reply.content}</p>
                              <div className="comment-tools">
                                {!reply.is_own && isAuthenticated && <button type="button" onClick={() => { setReporting(reply); setReportReason('spam'); }}>Báo cáo</button>}
                                {reply.is_own && <button type="button" onClick={() => deleteComment(reply)} disabled={busy}>Xóa</button>}
                              </div>
                            </div>
                          </div>
                        ))}
                      </div>
                    )}
                  </div>
                </article>
              ))}
            </div>}
          {data.pagination.pages > 1 && (
            <nav className="comment-pagination" aria-label="Phân trang bình luận">
              <button type="button" className="btn btn-ghost btn-sm" onClick={() => { setLoading(true); setPage((value) => value - 1); }} disabled={page <= 1}>Trước</button>
              <span>Trang {page} / {pageCount}</span>
              <button type="button" className="btn btn-ghost btn-sm" onClick={() => { setLoading(true); setPage((value) => value + 1); }} disabled={page >= pageCount}>Tiếp</button>
            </nav>
          )}
        </>
      )}

      {reporting && (
        <Modal title="Báo cáo bình luận" onClose={() => setReporting(null)}>
          <form onSubmit={submitReport}>
            <label className="field"><span>Lý do báo cáo</span>
              <select value={reportReason} onChange={(event) => setReportReason(event.target.value)}>
                <option value="spam">Spam</option>
                <option value="offensive">Nội dung xúc phạm</option>
                <option value="inappropriate_photo">Ảnh không phù hợp</option>
                <option value="other">Lý do khác</option>
              </select>
            </label>
            <label className="field"><span>Mô tả thêm (không bắt buộc)</span>
              <textarea rows="3" maxLength={2000} value={reportDescription} onChange={(event) => setReportDescription(event.target.value)} />
            </label>
            <div className="modal-actions">
              <button type="button" className="btn btn-ghost" onClick={() => setReporting(null)}>Hủy</button>
              <button type="submit" className="btn btn-primary" disabled={busy}>{busy ? 'Đang gửi...' : 'Gửi báo cáo'}</button>
            </div>
          </form>
        </Modal>
      )}
    </section>
  );
}

function LocationPicker({ route, plan, onClose, onAdded }) {
  const [source, setSource] = useState('public');
  const [query, setQuery] = useState('');
  const [recentSearches, setRecentSearches] = useState(() => getRecentLocationSearches());
  const [results, setResults] = useState([]);
  const [selected, setSelected] = useState(null);
  const [form, setForm] = useState({
    category: 'an_uong', estimated_cost: '', travel_mode: 'motorbike', note: '',
  });
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const destinationCityIds = (plan.destination_cities ?? (plan.destination_city ? [plan.destination_city] : []))
    .map((city) => city.id)
    .filter((id) => Number(id) > 0);
  const destinationCityFilter = destinationCityIds.join(',');

  const resetForm = () => setForm({
    category: 'an_uong', estimated_cost: '', travel_mode: 'motorbike', note: '',
  });

  const search = async (activeSource = source, cleanedOverride = null) => {
    const cleanedQuery = (cleanedOverride ?? query).trim();
    setLoading(true);
    setError('');
    try {
      if (activeSource === 'public') {
        const data = await locationService.directory({
          q: cleanedQuery,
          page: 1,
          per_page: 12,
          sort: 'rating',
          city_ids: destinationCityFilter,
        });
        setResults(data.locations ?? []);
      } else {
        setResults(await locationService.search(cleanedQuery));
      }
      if (cleanedQuery) {
        setRecentSearches(rememberLocationSearch(cleanedQuery));
      }
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    let active = true;
    locationService.directory({
      page: 1,
      per_page: 12,
      sort: 'rating',
      city_ids: destinationCityFilter,
    })
      .then((data) => { if (active) setResults(data.locations ?? []); })
      .catch((err) => { if (active) setError(err.message); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [destinationCityFilter]);

  const add = async () => {
    if (!selected) return;
    setBusy(true);
    setError('');
    try {
      await planService.addItem(route.id, {
        ...form,
        location_id: selected.id,
        estimated_cost: form.estimated_cost === '' ? 0 : Number(form.estimated_cost),
      });
      onAdded();
    } catch (err) { setError(err.message); } finally { setBusy(false); }
  };

  return (
    <Modal title="Thêm địa điểm" onClose={onClose} wide className="route-location-modal">
      <div className="route-location-subtitle">Vào {route.name}: chọn điểm đến và thiết lập cho lịch trình.</div>
      <div className="route-location-tabs" role="group" aria-label="Nguồn địa điểm">
        <button type="button" aria-pressed={source === 'public'} onClick={() => {
          setSource('public');
          setSelected(null);
          search('public');
        }}>Địa điểm công khai</button>
        <button type="button" aria-pressed={source === 'search'} onClick={() => {
          setSource('search');
          setSelected(null);
          setResults([]);
          setError('');
        }}>Tìm địa điểm mới</button>
      </div>
      <form className="route-location-search" onSubmit={(event) => { event.preventDefault(); search(); }}>
        <Icon name="search" size={17} aria-hidden="true" />
        <input
          value={query}
          onChange={(event) => setQuery(event.target.value)}
          placeholder={source === 'public' ? 'Tìm trong danh bạ địa điểm công khai' : 'Tìm địa điểm trên OpenStreetMap'}
          aria-label="Tìm địa điểm"
        />
        <button type="submit" className="btn btn-primary btn-sm" disabled={loading}>
          {loading ? 'Đang tìm...' : 'Tìm kiếm'}
        </button>
      </form>
      {source === 'public' && destinationCityIds.length > 0 && (
        <p className="route-location-destination-filter">
          Danh bạ chỉ hiện địa điểm thuộc ít nhất một điểm đến: {plan.destination_cities
            ?.map(cityLabel)
            .join(' · ') || plan.destination}
        </p>
      )}
      {recentSearches.length > 0 && (
        <div className="recent-location-searches" aria-label="Tên địa điểm đã tìm gần đây">
          <span>Tìm gần đây:</span>
          {recentSearches.map((name) => (
            <button
              type="button"
              key={name}
              onClick={() => {
                setQuery(name);
                search(source, name);
              }}
            >
              {name}
            </button>
          ))}
        </div>
      )}
      {error && <div className="inline-error" role="alert">{error}</div>}
      <div className="route-location-layout">
        <section className="route-location-results" aria-label="Kết quả địa điểm">
          <div className="route-location-result-heading">
            <strong>{source === 'public' ? 'Địa điểm đã được duyệt' : 'Kết quả tìm kiếm'}</strong>
            <span>{results.length} địa điểm</span>
          </div>
          {loading ? <LoadingStatus label="Đang tải địa điểm..." /> : results.length === 0 ? (
            <EmptyState
              title={source === 'public' ? 'Chưa có địa điểm công khai phù hợp' : 'Chưa có kết quả'}
              message={source === 'public' ? 'Thử từ khóa khác hoặc chuyển sang tìm địa điểm mới.' : 'Nhập tên địa điểm hoặc khu vực rồi tìm kiếm.'}
            />
          ) : (
            <div className="route-location-cards">
              {results.map((place) => {
                const photo = locationImageUrl(place.cover_photo_url);
                const ratingCount = Number(place.rating_count ?? 0);
                const isSelected = selected?.id !== undefined && selected?.id === place.id;
                return (
                  <div
                    key={place.id || place.provider_place_id}
                    role="button"
                    tabIndex={0}
                    className={`route-location-card ${isSelected ? 'is-selected' : ''}`}
                    aria-pressed={isSelected}
                    onClick={() => setSelected(place)}
                    onKeyDown={(event) => {
                      if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        setSelected(place);
                      }
                    }}
                  >
                    <span className="route-location-card-cover">
                      {photo
                        ? <img src={photo} alt={`Ảnh ${place.name}`} loading="lazy" />
                        : <span className="route-location-card-cover-empty">Ảnh địa điểm</span>}
                      {isSelected && <span className="route-location-selected">Đã chọn</span>}
                    </span>
                    <span className="route-location-card-copy">
                      <strong>{place.name}</strong>
                      <small>{place.address || 'Chưa có địa chỉ'}</small>
                      {place.description && <small className="route-location-card-desc">{place.description}</small>}
                      <span className="route-location-card-foot">
                        <span className="route-location-rating">
                          {ratingCount > 0
                            ? <>★ {Number(place.rating_avg).toFixed(1)} <small>({ratingCount} đánh giá)</small></>
                            : <small>Chưa có đánh giá</small>}
                        </span>
                        {place.id && (
                          <Link
                            className="route-location-review-link"
                            to={`/locations/${place.id}`}
                            target="_blank"
                            rel="noreferrer"
                            onClick={(event) => event.stopPropagation()}
                          >
                            Đọc đánh giá
                          </Link>
                        )}
                      </span>
                    </span>
                  </div>
                );
              })}
            </div>
          )}
        </section>
        <aside className="route-location-settings" aria-label="Thiết lập địa điểm đã chọn">
          {selected ? (
            <>
              <div className="route-location-selected-head">
                <strong>Thiết lập khi thêm vào route</strong>
                <span>{selected.name}</span>
                <small>{selected.address || 'Chưa có địa chỉ'}</small>
              </div>
              <fieldset className="route-location-choice">
                <legend>Mục trong lịch trình</legend>
                {CATEGORIES.map((category) => (
                  <button key={category} type="button" aria-pressed={form.category === category} className={form.category === category ? 'is-selected' : ''} onClick={() => setForm({ ...form, category })}>
                    {CATEGORY_LABELS[category]}
                  </button>
                ))}
              </fieldset>
              <label className="field"><span>Chi phí dự tính / người (VND)</span>
                <input
                  type="text"
                  inputMode="numeric"
                  autoComplete="off"
                  placeholder="0"
                  value={form.estimated_cost}
                  onChange={(event) => setForm({ ...form, estimated_cost: event.target.value.replace(/[^\d]/g, '') })}
                />
              </label>
              <fieldset className="route-location-choice">
                <legend>Phương tiện tới điểm này</legend>
                {TRAVEL_MODES.map((mode) => (
                  <button key={mode} type="button" aria-pressed={form.travel_mode === mode} className={form.travel_mode === mode ? 'is-selected' : ''} onClick={() => setForm({ ...form, travel_mode: mode })}>
                    {TRAVEL_MODE_LABELS[mode]}
                  </button>
                ))}
              </fieldset>
              <label className="field"><span>Ghi chú (tùy chọn)</span>
                <textarea rows="2" value={form.note} onChange={(event) => setForm({ ...form, note: event.target.value })} placeholder="Ví dụ: đặt bàn trước, giờ mở cửa..." />
              </label>
              <div className="modal-actions">
                <button type="button" className="btn btn-ghost" onClick={() => { setSelected(null); resetForm(); }}>Hủy</button>
                <button type="button" className="btn btn-primary" disabled={busy} onClick={add}>{busy ? 'Đang thêm...' : 'Thêm vào route'}</button>
              </div>
            </>
          ) : (
            <div className="route-location-empty-settings">
              <Icon name="pin" size={24} aria-hidden="true" />
              <strong>Chọn một địa điểm</strong>
              <span>Thông tin chi phí, danh mục và ghi chú sẽ hiện tại đây.</span>
            </div>
          )}
        </aside>
      </div>
    </Modal>
  );
}

function ItemEditor({ item, routes = [], memberCount, onClose, onSaved, setError }) {
  const [form, setForm] = useState({
    category: item.category, travel_mode: item.travel_mode,
    estimated_cost: item.estimated_cost === null || item.estimated_cost === undefined ? '' : String(item.estimated_cost),
    note: item.note || '',
    route_id: item.route_id ?? '',
  });
  const memberTotal = Math.max(1, Number(memberCount) || 1);
  const estimatedPerPerson = form.estimated_cost === '' ? 0 : Number(form.estimated_cost);
  const save = async () => {
    try {
      const nextRouteId = Number(form.route_id);
      if (nextRouteId > 0 && nextRouteId !== Number(item.route_id)) {
        const sourceRoute = routes.find((route) => route.id === Number(item.route_id));
        const targetRoute = routes.find((route) => route.id === nextRouteId);
        await planService.moveItem(item.id, {
          route_id: nextRouteId,
          source_ids: (sourceRoute?.items ?? []).map((entry) => entry.id),
          target_ids: (targetRoute?.items ?? []).map((entry) => entry.id),
        });
      }
      await planService.updateItem(item.id, {
        category: form.category,
        travel_mode: form.travel_mode,
        estimated_cost: estimatedPerPerson,
        note: form.note,
      });
      onSaved();
    } catch (err) { setError(err.message); }
  };
  return (
    <Modal title="Sửa địa điểm" onClose={onClose}>
      <div className="two-cols">
        <label className="field"><span>Mục</span><select value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })}>
          {CATEGORIES.map((c) => <option key={c} value={c}>{CATEGORY_LABELS[c]}</option>)}
        </select></label>
        <label className="field"><span>Phương tiện</span><select value={form.travel_mode} onChange={(e) => setForm({ ...form, travel_mode: e.target.value })}>
          {TRAVEL_MODES.map((m) => <option key={m} value={m}>{TRAVEL_MODE_LABELS[m]}</option>)}
        </select></label>
      </div>
      {routes.length > 1 && (
        <label className="field"><span>Chuyển sang route</span>
          <select value={form.route_id} onChange={(e) => setForm({ ...form, route_id: e.target.value })}>
            {routes.map((route) => <option key={route.id} value={route.id}>{routeCardTitle(route)}</option>)}
          </select>
        </label>
      )}
      <label className="field"><span>Chi phí dự tính / người</span>
        <input type="text" inputMode="numeric" autoComplete="off" placeholder="0" value={form.estimated_cost} onChange={(e) => setForm({ ...form, estimated_cost: e.target.value.replace(/[^\d]/g, '') })} />
      </label>
      <div className="field">
        <span>Chi phí dự tính cả nhóm ({memberTotal} người)</span>
        <div className="field-static">{formatVnd(estimatedPerPerson * memberTotal)}</div>
      </div>
      <label className="field"><span>Ghi chú</span><textarea rows="2" value={form.note} onChange={(e) => setForm({ ...form, note: e.target.value })} /></label>
      <div className="modal-actions"><button type="button" className="btn btn-ghost" onClick={onClose}>Hủy</button><button type="button" className="btn btn-primary" onClick={save}>Lưu</button></div>
    </Modal>
  );
}

function RouteEditor({ route, onClose, onSaved, setError }) {
  const [name, setName] = useState(route.name);
  const [day, setDay] = useState(route.day_number ?? 1);
  const save = async () => {
    try { await planService.updateRoute(route.id, { name, day_number: Number(day) }); onSaved(); }
    catch (err) { setError(err.message); }
  };
  return (
    <Modal title="Sửa route" onClose={onClose}>
      <label className="field"><span>Tên route</span><input value={name} onChange={(e) => setName(e.target.value)} /></label>
      <label className="field"><span>Ngày thứ</span><input type="number" min="1" value={day} onChange={(e) => setDay(e.target.value)} /></label>
      <div className="modal-actions"><button type="button" className="btn btn-ghost" onClick={onClose}>Hủy</button><button type="button" className="btn btn-primary" onClick={save}>Lưu</button></div>
    </Modal>
  );
}

function PlanEditor({ plan, onClose, onSaved, setError }) {
  const [selectedCities, setSelectedCities] = useState(
    plan.destination_cities?.length ? plan.destination_cities : (plan.destination_city ? [plan.destination_city] : [])
  );
  const [form, setForm] = useState({
    title: plan.title, destination: plan.destination || plan.destination_name || '',
    destination_city_id: plan.destination_city_id ? String(plan.destination_city_id) : '',
    destination_city_ids: (plan.destination_cities?.length
      ? plan.destination_cities
      : (plan.destination_city ? [plan.destination_city] : [])).map((city) => String(city.id)),
    description: plan.description || '', type: plan.type || PLAN_TYPES[0],
    start_date: plan.start_date || '', end_date: plan.end_date || '',
  });
  const addCity = (city) => {
    if (!city || selectedCities.some((selected) => String(selected.id) === String(city.id))) return;
    if (selectedCities.length >= 20) {
      setError('Mỗi plan chọn tối đa 20 điểm đến.');
      return;
    }
    const nextCities = [...selectedCities, city];
    setSelectedCities(nextCities);
    setForm((previous) => ({
      ...previous,
      destination: selectedCities.length === 0 ? cityLabel(city) : previous.destination,
      destination_city_id: String(nextCities[0].id),
      destination_city_ids: nextCities.map((destinationCity) => String(destinationCity.id)),
    }));
  };
  const removeCity = (cityId) => {
    const nextCities = selectedCities.filter((city) => String(city.id) !== String(cityId));
    setSelectedCities(nextCities);
    setForm((previous) => ({
      ...previous,
      destination: nextCities.length > 0 ? cityLabel(nextCities[0]) : '',
      destination_city_id: nextCities.length > 0 ? String(nextCities[0].id) : '',
      destination_city_ids: nextCities.map((city) => String(city.id)),
    }));
  };
  const save = async () => {
    try {
      await planService.update(plan.id, {
        ...form,
        destination_city_id: selectedCities[0]?.id ?? null,
        destination_city_ids: selectedCities.map((city) => Number(city.id)),
        start_date: form.start_date || null,
        end_date: form.end_date || null,
      });
      onSaved();
    } catch (err) { setError(err.message); }
  };
  return (
    <Modal title="Sửa plan" onClose={onClose}>
      <label className="field"><span>Tên plan</span><input value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} /></label>
      <label className="field"><span>Loại hình du lịch</span>
        <select value={form.type} onChange={(event) => setForm({ ...form, type: event.target.value })}>
          {!PLAN_TYPES.includes(form.type) && (
            <option value={form.type}>{PLAN_TYPE_LABELS[form.type] || form.type} (hiện tại)</option>
          )}
          {PLAN_TYPES.map((type) => <option key={type} value={type}>{PLAN_TYPE_LABELS[type] || type}</option>)}
        </select>
      </label>
      <div className="field"><span>Điểm đến</span>
        <div className="selected-destination-list" aria-label="Điểm đến đã chọn">
          {selectedCities.map((city, index) => (
            <span className="selected-destination-chip" key={city.id}>
              {index === 0 && <strong>Chính:</strong>}
              {cityLabel(city)}
              <button type="button" aria-label={`Xóa ${cityLabel(city)}`} onClick={() => removeCity(city.id)}>×</button>
            </span>
          ))}
        </div>
        <CityPicker
          key={selectedCities.length}
          selectedCity={null}
          defaultValue=""
          onSelect={addCity}
          required={selectedCities.length === 0}
        />
        <small className="city-picker-hint">Chọn tối đa 20 thành phố/vùng; điểm đầu tiên là điểm đến chính.</small>
      </div>
      <label className="field"><span>Mô tả</span><textarea rows="3" value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} /></label>
      <div className="two-cols">
        <label className="field"><span>Ngày bắt đầu</span><input type="date" value={form.start_date} onChange={(e) => setForm({ ...form, start_date: e.target.value })} /></label>
        <label className="field"><span>Ngày kết thúc</span><input type="date" value={form.end_date} onChange={(e) => setForm({ ...form, end_date: e.target.value })} /></label>
      </div>
      <div className="modal-actions"><button type="button" className="btn btn-ghost" onClick={onClose}>Hủy</button><button type="button" className="btn btn-primary" onClick={save}>Lưu</button></div>
    </Modal>
  );
}

/** Số ngày suy ra từ khoảng ngày; null khi thiếu/không hợp lệ để cho phép nhập tay. */
function daysBetween(start, end) {
  if (!start || !end) return null;
  const from = new Date(`${start}T00:00:00`);
  const to = new Date(`${end}T00:00:00`);
  if (Number.isNaN(from.getTime()) || Number.isNaN(to.getTime()) || to < from) return null;
  return Math.min(30, Math.round((to - from) / 86400000) + 1);
}

/** 3 nút nhanh cạnh tiêu đề plan: thông tin, chờ duyệt, thành viên. */
function PlanQuickPanels({ plan, onReload, setError }) {
  const [open, setOpen] = useState(null);
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(false);
  const [busy, setBusy] = useState('');
  const [memberToRemove, setMemberToRemove] = useState(null);

  const loadMembers = useCallback(async () => {
    setLoading(true);
    try {
      setData(await planService.members(plan.id));
      setError('');
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  }, [plan.id, setError]);

  const openTab = (key) => {
    if (open === key) {
      setOpen(null);
      return;
    }
    setOpen(key);
    if (key === 'members' || key === 'pending') loadMembers();
  };

  const act = async (key, fn) => {
    setBusy(key);
    try {
      await fn();
      await loadMembers();
      await onReload();
      setError('');
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy('');
    }
  };

  const tabs = [
    { key: 'members', label: 'Danh sách thành viên' },
    { key: 'pending', label: 'Danh sách chờ duyệt' },
    { key: 'info', label: 'Thông tin plan' },
  ];
  const pendingCount = data?.pending?.length ?? 0;

  return (
    <div className="plan-quick">
      <div className="plan-quick-tabs" role="tablist" aria-label="Thông tin nhanh của plan">
        {tabs.map((tab) => (
          <button
            key={tab.key}
            type="button"
            role="tab"
            aria-selected={open === tab.key}
            className={`plan-quick-tab ${open === tab.key ? 'is-active' : ''}`}
            onClick={() => openTab(tab.key)}
          >
            {tab.label}{tab.key === 'pending' && pendingCount > 0 ? ` (${pendingCount})` : ''}
            {open === tab.key && <Icon name="up" size={12} />}
          </button>
        ))}
      </div>

      {open && (
        <div className="plan-quick-panel" role="tabpanel">
          {open === 'info' && <PlanInfoRows plan={plan} onReload={onReload} setError={setError} />}

          {open === 'members' && (
            !data ? <p className="plan-quick-empty">{loading ? 'Đang tải danh sách...' : 'Chưa có dữ liệu'}</p>
              : data.members.length === 0 ? <p className="plan-quick-empty">Chưa có thành viên</p>
                : (
                  <ul className="plan-quick-list">
                    {data.members.map((member) => (
                      <li key={member.id} className="plan-quick-row">
                        <span className="plan-quick-avatar" aria-hidden="true">{member.name.slice(0, 1).toUpperCase()}</span>
                        <span className="plan-quick-row-name">
                          <strong>{member.name}</strong>
                          <AchievementStars stars={member.achievement_stars} />
                          <small>
                            {MEMBER_ROLE_LABELS[member.role] || member.role}
                            {plan.plan_tier === 'premium' && member.has_unsettled_costs && (
                              <> · <span className="badge badge-warning">Chưa tất toán</span></>
                            )}
                          </small>
                        </span>
                        {member.role !== 'truong_nhom' && (
                          <span className="plan-quick-actions">
                            <button
                              type="button"
                              className="is-reject"
                              disabled={busy === `remove-${member.id}`}
                              onClick={() => setMemberToRemove(member)}
                            >
                              Xóa
                            </button>
                          </span>
                        )}
                      </li>
                    ))}
                  </ul>
                )
          )}

          {open === 'pending' && (
            !data ? <p className="plan-quick-empty">{loading ? 'Đang tải danh sách...' : 'Chưa có dữ liệu'}</p>
              : data.pending.length === 0 ? <p className="plan-quick-empty">Không có yêu cầu chờ duyệt</p>
                : (
                  <ul className="plan-quick-list">
                    {data.pending.map((request) => (
                      <li key={request.id} className="plan-quick-row">
                        <span className="plan-quick-avatar" aria-hidden="true">{request.name.slice(0, 1).toUpperCase()}</span>
                        <span className="plan-quick-row-name">
                          <strong>{request.name}</strong>
                          <AchievementStars stars={request.achievement_stars} />
                          <small>Chờ duyệt</small>
                        </span>
                        <span className="plan-quick-actions">
                          <button
                            type="button"
                            className="is-approve"
                            disabled={busy === `approve-${request.id}`}
                            onClick={() => act(`approve-${request.id}`, () => planService.approveMember(plan.id, request.id))}
                          >
                            Duyệt
                          </button>
                          <button
                            type="button"
                            className="is-reject"
                            disabled={busy === `reject-${request.id}`}
                            onClick={() => act(`reject-${request.id}`, () => planService.rejectMember(plan.id, request.id))}
                          >
                            Từ chối
                          </button>
                        </span>
                      </li>
                    ))}
                  </ul>
                )
          )}
        </div>
      )}
      {memberToRemove && (
        <Modal
          title={memberToRemove.has_unsettled_costs ? 'Phát hiện thành viên chưa tất toán' : 'Xóa thành viên'}
          onClose={() => setMemberToRemove(null)}
        >
          <p>
            {memberToRemove.has_unsettled_costs
              ? <><strong>{memberToRemove.name}</strong> chưa tất toán các khoản chi phí trong plan <strong>{plan.title}</strong>, có chắc muốn xóa?</>
              : <>Bạn có chắc muốn xóa <strong>{memberToRemove.name}</strong> khỏi plan <strong>{plan.title}</strong>?</>}
          </p>
          {memberToRemove.has_unsettled_costs && (
            <p className="plan-cost-warning">
              Thành viên này còn khoản chi phí Premium chưa tất toán. Nếu đã phát sinh giao dịch, lịch sử chi phí sẽ được giữ lại để đối chiếu.
            </p>
          )}
          <div className="modal-actions">
            <button type="button" className="btn btn-ghost" onClick={() => setMemberToRemove(null)}>Hủy</button>
            <button
              type="button"
              className="btn btn-danger"
              disabled={busy === `remove-${memberToRemove.id}`}
              onClick={async () => {
                await act(`remove-${memberToRemove.id}`, () => planService.removeMember(plan.id, memberToRemove.id));
                setMemberToRemove(null);
              }}
            >
              {busy === `remove-${memberToRemove.id}` ? 'Đang xóa...' : 'Xóa thành viên'}
            </button>
          </div>
        </Modal>
      )}
    </div>
  );
}

function PlanInfoRows({ plan, onReload, setError }) {
  return (
    <dl className="plan-quick-rows">
      <div><dt>id</dt><dd>{String(plan.id).padStart(3, '0')}</dd></div>
      <div><dt>Trạng thái</dt><dd>{VISIBILITY_LABELS[plan.visibility] || plan.visibility}</dd></div>
      <div><dt>Mã mời</dt><dd>{plan.invite_code || '—'}</dd></div>
      <div><dt>Số ngày</dt><dd><PlanDurationField key={`${plan.id}-${plan.duration_days ?? ''}`} plan={plan} onReload={onReload} setError={setError} /></dd></div>
      <div><dt>Loại plan</dt><dd>{PLAN_TIER_LABELS[plan.plan_tier] || plan.plan_tier}</dd></div>
    </dl>
  );
}

function PlanDurationField({ plan, onReload, setError }) {
  const computed = daysBetween(plan.start_date, plan.end_date);
  const [value, setValue] = useState(plan.duration_days ?? '');
  const [saving, setSaving] = useState(false);

  // Có đủ ngày bắt đầu + kết thúc thì luôn hiển thị số ngày tự tính.
  if (computed !== null) {
    return (
      <span className="plan-quick-auto" title="Tự động tính từ ngày bắt đầu và ngày kết thúc">
        {computed} ngày
      </span>
    );
  }

  const valid = value === '' || (Number(value) >= 1 && Number(value) <= 30);
  const changed = String(value) !== String(plan.duration_days ?? '');
  const save = async () => {
    setSaving(true);
    try {
      await planService.update(plan.id, { duration_days: value === '' ? null : Number(value) });
      setError('');
      await onReload();
    } catch (err) {
      setError(err.message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <span className="plan-quick-days">
      <input
        type="number" min="1" max="30" inputMode="numeric" placeholder="Trống"
        aria-label="Số ngày của plan"
        value={value}
        onChange={(event) => setValue(event.target.value)}
      />
      <button type="button" className="btn btn-sm btn-primary" onClick={save} disabled={saving || !changed || !valid}>
        {saving ? 'Đang lưu...' : 'Lưu'}
      </button>
    </span>
  );
}
