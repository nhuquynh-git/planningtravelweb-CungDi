import { useEffect, useState } from 'react';
import { locationService } from '../services/locationService';

export default function SubmissionPhoto({ submissionId, className, alt }) {
  const [src, setSrc] = useState('');
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let active = true;
    let objectUrl = '';
    locationService.submissionPhoto(submissionId)
      .then((blob) => {
        if (!active) return;
        objectUrl = URL.createObjectURL(blob);
        setSrc(objectUrl);
      })
      .catch(() => { if (active) setFailed(true); });

    return () => {
      active = false;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [submissionId]);

  if (!src) return <div className={`${className} submission-photo-placeholder`}>{failed ? 'Không tải được ảnh' : 'Đang tải ảnh...'}</div>;
  return <img className={className} src={src} alt={alt} />;
}
