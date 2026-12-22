import Icon from './Icons';

export default function AchievementStars({ stars = 0 }) {
  const count = Number(stars) || 0;

  return (
    <span className="achievement-stars" title={`${count.toLocaleString('vi-VN')} sao thành tựu`} aria-label={`${count.toLocaleString('vi-VN')} sao thành tựu`}>
      <Icon name="premium" size={13} />
      <span>{count.toLocaleString('vi-VN')}</span>
    </span>
  );
}
