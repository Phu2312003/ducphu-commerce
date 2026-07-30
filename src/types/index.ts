export interface User {
  id: string
  email: string
  full_name: string
  phone?: string | null
  role: 'user' | 'admin'
  role_label?: string
  is_active?: boolean
  last_login_at?: string | null
  created_at?: string
}

export interface Category {
  id: string
  parent_id?: string | null
  name: string
  slug: string
  description?: string | null
  image_url?: string | null
  is_active: boolean
  display_order: number
  product_count?: number
  parent_name?: string | null
}

export interface ProductImage {
  id?: string
  image_url: string
  alt_text?: string | null
  is_primary?: boolean
  display_order?: number
}

export type MediaUsage = 'general' | 'product' | 'category' | 'banner' | 'news' | 'page' | 'logo'

export interface MediaUsageReference {
  resource: string
  resource_id?: string | null
  field: string
}

export interface MediaAsset {
  id: string
  url: string
  filename: string
  source: 'uploaded' | 'database'
  mime_type?: string | null
  width?: number | null
  height?: number | null
  size?: number | null
  created_at?: string | null
  usages: MediaUsageReference[]
  usage_count: number
}

export interface MediaPagination {
  page: number
  per_page: number
  total: number
  last_page: number
}

export interface UploadedMedia {
  url: string
  filename: string
  path: string
  usage: MediaUsage
  mime_type: string
  size: number
  width: number
  height: number
  source_mime_type: string
  source_size: number
  source_width: number
  source_height: number
  normalized: boolean
}

export interface Product {
  id: string
  category_id?: string | null
  name: string
  slug: string
  sku?: string | null
  short_description?: string | null
  description?: string | null
  price: number
  compare_at_price?: number | null
  stock: number
  images: string[]
  primary_image?: string | null
  gallery?: ProductImage[]
  is_featured: boolean
  is_active: boolean
  status?: 'published' | 'draft' | 'archived'
  created_at: string
  category?: Pick<Category, 'id' | 'name' | 'slug'> | null
}

export interface Banner {
  id: string
  title?: string | null
  subtitle?: string | null
  image_url: string
  link_url?: string | null
  position?: string
  is_active: boolean
  display_order: number
}

export interface NewsArticle {
  id: string
  title: string
  slug: string
  excerpt?: string | null
  content?: string | null
  thumbnail_url?: string | null
  status: 'draft' | 'published'
  published_at?: string | null
  created_at?: string | null
  author_name?: string | null
}

export interface PageContent {
  id?: string
  slug: string
  title: string
  summary?: string | null
  content?: string | null
  banner_url?: string | null
  is_active: boolean
  updated_at?: string | null
}

export interface SiteSettings {
  site_name: string
  site_logo?: string
  site_description?: string
  contact_phone?: string
  contact_email?: string
  contact_address?: string
  facebook_url?: string
  instagram_url?: string
  youtube_url?: string
  hero_title?: string
  hero_subtitle?: string
}

export interface CartItem {
  product: Product
  quantity: number
  subtotal?: number
}

export interface Cart {
  id?: string | null
  items: CartItem[]
  total: number
  item_count: number
}

export interface OrderItem {
  id: string
  product_id: string
  product_name: string
  product_slug?: string
  product_image?: string | null
  product_price: number
  quantity: number
  subtotal: number
}

export interface Payment {
  id: string
  provider: string
  provider_reference?: string | null
  provider_order_code?: string | null
  status_token?: string | null
  checkout_url?: string | null
  bank_code?: string | null
  bank_account_number?: string | null
  bank_account_name?: string | null
  qr_payload?: string | null
  qr_image_url?: string | null
  amount: number
  status: 'pending' | 'paid' | 'failed' | 'refunded'
  paid_at?: string | null
  notes?: string | null
  provider_payload?: Record<string, unknown>
}

export interface Order {
  id: string
  order_number: string
  user_id?: string | null
  status: 'pending' | 'confirmed' | 'shipping' | 'completed' | 'cancelled'
  payment_status: 'pending' | 'paid' | 'failed' | 'refunded'
  subtotal: number
  shipping_fee: number
  discount_amount: number
  total_amount: number
  customer_name: string
  customer_email?: string | null
  customer_phone: string
  shipping_address: string
  shipping_city?: string | null
  shipping_district?: string | null
  shipping_ward?: string | null
  notes?: string | null
  created_at: string
  order_items?: OrderItem[]
  payment?: Payment | null
}

export interface ContactReply {
  id: string
  contact_id: string
  admin_user_id?: string | null
  admin_name?: string | null
  admin_email?: string | null
  subject: string
  message: string
  mail_status: 'sent' | 'failed'
  mail_error?: string | null
  sent_at?: string | null
  created_at: string
}

export interface ContactItem {
  id: string
  name: string
  email?: string | null
  phone?: string | null
  subject?: string | null
  message: string
  status: 'new' | 'processing' | 'resolved' | 'closed'
  mail_status?: 'pending' | 'sent' | 'failed' | 'skipped'
  mail_error?: string | null
  notified_at?: string | null
  last_replied_at?: string | null
  created_at: string
  replies?: ContactReply[]
}

export interface AdminActivityLog {
  id: string
  admin_user_id?: string | null
  admin_name?: string | null
  admin_email?: string | null
  action: string
  entity_type: string
  entity_id?: string | null
  summary: string
  metadata?: Record<string, unknown>
  ip_address?: string | null
  user_agent?: string | null
  created_at: string
}

export interface AdminSession {
  id: string
  user_id: string
  admin_name?: string | null
  admin_email?: string | null
  ip_address?: string | null
  user_agent?: string | null
  started_at: string
  last_seen_at: string
  ended_at?: string | null
  is_active: boolean
}

export interface BootstrapData {
  settings: SiteSettings
  banners: Banner[]
  categories: Category[]
  featured_products: Product[]
  latest_news: NewsArticle[]
  about_page?: PageContent | null
  contact_page?: PageContent | null
}

export interface ApiResponse<T> {
  success: boolean
  message: string
  data: T
  errors?: Record<string, string[]>
}
