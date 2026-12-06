export const APP_VERSION = '1.0.0';

export function isVersionLower(current: string, minimum: string): boolean {
  const cur = current.split('.').map((n) => Number.parseInt(n, 10) || 0);
  const min = minimum.split('.').map((n) => Number.parseInt(n, 10) || 0);
  const len = Math.max(cur.length, min.length);

  for (let i = 0; i < len; i++) {
    const a = cur[i] ?? 0;
    const b = min[i] ?? 0;
    if (a < b) return true;
    if (a > b) return false;
  }

  return false;
}
