import { useState } from 'react';
import { API_ORIGIN } from '../services/apiConfig';

export default function UserAvatar({ className, name, src }) {
  const avatarPath = typeof src === 'string' ? src.trim() : '';
  const avatarUrl = avatarPath.startsWith('/') ? `${API_ORIGIN}${avatarPath}` : avatarPath;
  const [failedUrl, setFailedUrl] = useState('');
  const initial = String(name || 'U').trim().slice(0, 1).toUpperCase() || 'U';

  return (
    <span className={`${className} user-avatar`} aria-hidden="true">
      {avatarUrl && failedUrl !== avatarUrl ? (
        <img src={avatarUrl} alt="" onError={() => setFailedUrl(avatarUrl)} />
      ) : initial}
    </span>
  );
}
