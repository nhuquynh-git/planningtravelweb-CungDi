const API_ORIGIN = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8001/api').replace(/\/api\/?$/, '');

const TYPE_LABELS = {
  restaurant: 'Nhà hàng',
  cafe: 'Cà phê',
  fast_food: 'Đồ ăn nhanh',
  hotel: 'Khách sạn',
  guest_house: 'Nhà nghỉ',
  attraction: 'Điểm tham quan',
  museum: 'Bảo tàng',
  park: 'Công viên',
  viewpoint: 'Điểm ngắm cảnh',
  supermarket: 'Siêu thị',
};

const CLASS_LABELS = {
  amenity: 'Ăn uống & tiện ích',
  historic: 'Di tích',
  leisure: 'Vui chơi',
  natural: 'Thiên nhiên',
  shop: 'Mua sắm',
  tourism: 'Du lịch & lưu trú',
};

export function locationImageUrl(path) {
  if (!path) return '';
  return path.startsWith('/') ? `${API_ORIGIN}${path}` : path;
}

export function locationTypeLabel(location) {
  if (location.provider === 'manual') return 'Tọa độ cộng đồng';
  return TYPE_LABELS[location.provider_type]
    || CLASS_LABELS[location.provider_class]
    || location.provider_type?.replaceAll('_', ' ')
    || 'Địa điểm';
}

export function formatRating(value) {
  return Number(value || 0).toFixed(1).replace('.', ',');
}
