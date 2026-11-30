export const PHOTO_MAX_BYTES = 5 * 1024 * 1024;
export const PHOTO_ACCEPT = 'image/jpeg,image/png,image/webp';

const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

export function validatePhoto(file) {
  if (!file) return;
  if (!TYPES.includes(file.type)) throw new Error('Chỉ nhận ảnh jpg, png hoặc webp');
  if (file.size > PHOTO_MAX_BYTES) throw new Error('Ảnh tối đa 5MB');
}
