import type {
  AdminActivityLog,
  AdminSession,
  Banner,
  Category,
  ContactItem,
  ContactReply,
  MediaAsset,
  MediaPagination,
  MediaUsage,
  NewsArticle,
  Order,
  PageContent,
  Product,
  SiteSettings,
  UploadedMedia,
  User,
} from '../../types'
import { api } from '../lib/api'
import { ADMIN_AUTH_TOKEN_KEY } from '../lib/authKeys'

const adminAuthOptions = { tokenStorageKey: ADMIN_AUTH_TOKEN_KEY }

export const adminService = {
  dashboard() {
    return api.get<{
      overview: {
        total_revenue: number
        total_orders: number
        total_products: number
        low_stock_count: number
        total_users: number
        recent_orders: Order[]
        low_stock_products: Product[]
      }
    }>('/admin/dashboard', adminAuthOptions)
  },
  activity(limit = 80) {
    return api.get<{ activities: AdminActivityLog[]; sessions: AdminSession[] }>(
      `/admin/activity?limit=${limit}`,
      adminAuthOptions
    )
  },
  logoutActivity() {
    return api.post<Record<string, never>>('/admin/activity/logout', {}, adminAuthOptions)
  },
  categories() {
    return api.get<{ items: Category[] }>('/admin/categories', adminAuthOptions)
  },
  createCategory(payload: Partial<Category>) {
    return api.post<{ category: Category }>('/admin/categories', payload, adminAuthOptions)
  },
  updateCategory(id: string, payload: Partial<Category>) {
    return api.put<{ category: Category }>(`/admin/categories/${id}`, payload, adminAuthOptions)
  },
  deleteCategory(id: string) {
    return api.delete<Record<string, never>>(`/admin/categories/${id}`, adminAuthOptions)
  },
  products() {
    return api.get<{ items: Product[] }>('/admin/products', adminAuthOptions)
  },
  product(id: string) {
    return api.get<{ product: Product }>(`/admin/products/${id}`, adminAuthOptions)
  },
  createProduct(payload: Record<string, unknown>) {
    return api.post<{ product: Product }>('/admin/products', payload, adminAuthOptions)
  },
  updateProduct(id: string, payload: Record<string, unknown>) {
    return api.put<{ product: Product }>(`/admin/products/${id}`, payload, adminAuthOptions)
  },
  deleteProduct(id: string) {
    return api.delete<{ deleted: boolean; archived: boolean; message: string }>(
      `/admin/products/${id}`,
      adminAuthOptions
    )
  },
  banners() {
    return api.get<{ items: Banner[] }>('/admin/banners', adminAuthOptions)
  },
  saveBanner(payload: Partial<Banner>, id?: string) {
    return id
      ? api.put<{ banner: Banner }>(`/admin/banners/${id}`, payload, adminAuthOptions)
      : api.post<{ banner: Banner }>('/admin/banners', payload, adminAuthOptions)
  },
  deleteBanner(id: string) {
    return api.delete<Record<string, never>>(`/admin/banners/${id}`, adminAuthOptions)
  },
  news() {
    return api.get<{ items: NewsArticle[] }>('/admin/news', adminAuthOptions)
  },
  saveNews(payload: Partial<NewsArticle>, id?: string) {
    return id
      ? api.put<{ article: NewsArticle }>(`/admin/news/${id}`, payload, adminAuthOptions)
      : api.post<{ article: NewsArticle }>('/admin/news', payload, adminAuthOptions)
  },
  deleteNews(id: string) {
    return api.delete<Record<string, never>>(`/admin/news/${id}`, adminAuthOptions)
  },
  settings() {
    return api.get<{ settings: SiteSettings }>('/admin/settings', adminAuthOptions)
  },
  updateSettings(payload: Partial<SiteSettings>) {
    return api.put<{ settings: SiteSettings }>('/admin/settings', payload, adminAuthOptions)
  },
  page(slug: string) {
    return api.get<{ page: PageContent }>(`/admin/pages/${slug}`, adminAuthOptions)
  },
  updatePage(slug: string, payload: Partial<PageContent>) {
    return api.put<{ page: PageContent }>(`/admin/pages/${slug}`, payload, adminAuthOptions)
  },
  contacts(status?: string) {
    return api.get<{ items: ContactItem[] }>(
      `/admin/contacts${status ? `?status=${status}` : ''}`,
      adminAuthOptions
    )
  },
  updateContact(id: string, status: string) {
    return api.patch<Record<string, never>>(`/admin/contacts/${id}`, { status }, adminAuthOptions)
  },
  replyContact(id: string, payload: { subject: string; message: string }) {
    return api.post<{ reply: ContactReply; contact: ContactItem }>(
      `/admin/contacts/${id}/reply`,
      payload,
      adminAuthOptions
    )
  },
  users(search?: string, role?: string) {
    const qs = new URLSearchParams()
    if (search) qs.set('search', search)
    if (role) qs.set('role', role)
    return api.get<{ items: User[] }>(
      `/admin/users${qs.toString() ? `?${qs.toString()}` : ''}`,
      adminAuthOptions
    )
  },
  createUser(payload: Record<string, unknown>) {
    return api.post<{ user: User }>('/admin/users', payload, adminAuthOptions)
  },
  updateUser(id: string, payload: Record<string, unknown>) {
    return api.put<{ user: User }>(`/admin/users/${id}`, payload, adminAuthOptions)
  },
  deleteUser(id: string) {
    return api.delete<{ deleted: boolean; user: User }>(`/admin/users/${id}`, adminAuthOptions)
  },
  orders(status?: string) {
    return api.get<{ items: Order[] }>(
      `/admin/orders${status ? `?status=${status}` : ''}`,
      adminAuthOptions
    )
  },
  order(id: string) {
    return api.get<{ order: Order }>(`/admin/orders/${id}`, adminAuthOptions)
  },
  updateOrderStatus(id: string, status: string) {
    return api.patch<{ order: Order }>(`/admin/orders/${id}/status`, { status }, adminAuthOptions)
  },
  updateOrderPayment(id: string, status: string, notes?: string) {
    return api.patch<{ order: Order }>(
      `/admin/orders/${id}/payment`,
      { status, notes },
      adminAuthOptions
    )
  },
  syncPayosOrder(id: string) {
    return api.post<{ order: Order; payment?: Order['payment']; payos_status?: string }>(
      `/admin/orders/${id}/payos-sync`,
      {},
      adminAuthOptions
    )
  },
  forceClosePayosOrder(id: string, confirmation: string, reason: string) {
    return api.post<{ order: Order }>(
      `/admin/orders/${id}/payos-force-close`,
      { confirmation, reason },
      adminAuthOptions
    )
  },
  deleteOrder(id: string) {
    return api.delete<{ deleted: boolean; retained?: boolean; order: Order }>(
      `/admin/orders/${id}`,
      adminAuthOptions
    )
  },
  media(query = '', page = 1) {
    const params = new URLSearchParams({ page: String(page) })
    if (query.trim()) params.set('q', query.trim())
    return api.get<{ items: MediaAsset[]; pagination: MediaPagination }>(
      `/admin/media?${params.toString()}`,
      adminAuthOptions
    )
  },
  async uploadImage(file: File, usage: MediaUsage = 'general') {
    const formData = new FormData()
    formData.append('file', file)
    formData.append('usage', usage)
    return api.post<UploadedMedia>('/admin/uploads', formData, adminAuthOptions)
  },
}
