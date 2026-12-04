import Icon from '../components/Icons';

function Placeholder({ icon, title, message }) {
  return (
    <div className="page-shell placeholder-page">
      <div className="placeholder-icon"><Icon name={icon} size={32} /></div>
      <h2>{title}</h2>
      <p>{message}</p>
    </div>
  );
}

export const MiniGames = () => (
  <Placeholder icon="game" title="Gợi ý mini game" message="Màn hình mini game và affiliate sẽ được dựng ở giai đoạn 3." />
);
export const PremiumHistory = () => (
  <Placeholder icon="premium" title="Lịch sử mua và dùng lượt" message="Màn hình lịch sử mua và dùng lượt sẽ được hoàn thiện ở giai đoạn sau." />
);
export const Notifications = () => (
  <Placeholder icon="bell" title="Thông báo" message="Bạn chưa có thông báo mới." />
);
