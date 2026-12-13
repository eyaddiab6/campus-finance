export interface ApiPage<T> {
  data: T[];
  links?: { first: string; last: string; prev: string | null; next: string | null };
  meta: { current_page: number; last_page: number; total: number; categories?: string[] };
}
export const emptyPageMeta = () => ({ current_page: 1, last_page: 1, total: 0 });
