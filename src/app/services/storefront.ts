import type { BootstrapData, Category, NewsArticle, PageContent, Product } from '../../types'
import { api } from '../lib/api'

export const storefrontService = {
  bootstrap() {
    return api.get<BootstrapData>('/bootstrap')
  },
  categories() {
    return api.get<{ items: Category[] }>('/categories')
  },
  products(params: Record<string, string | undefined>) {
    const search = new URLSearchParams()
    Object.entries(params).forEach(([key, value]) => {
      if (value) search.set(key, value)
    })
    return api.get<{ items: Product[]; meta: { total: number } }>(`/products?${search.toString()}`)
  },
  product(slug: string) {
    return api.get<{ product: Product; related_products: Product[] }>(`/products/${slug}`)
  },
  news() {
    return api.get<{ items: NewsArticle[] }>('/news')
  },
  newsDetail(slug: string) {
    return api.get<{ article: NewsArticle }>(`/news/${slug}`)
  },
  page(slug: string) {
    return api.get<{ page: PageContent }>(`/pages/${slug}`)
  },
  contact(payload: {
    name: string
    email?: string
    phone?: string
    subject?: string
    message: string
  }) {
    return api.post<{ contact: { id: string } }>('/contact', payload)
  },
}
