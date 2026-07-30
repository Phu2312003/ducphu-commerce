import { useEffect, useState } from 'react'
import type { PageContent } from '../../../types'
import { storefrontService } from '../../services/storefront'
import { PageLoader } from '../../components/shared/PageLoader'
import { getErrorMessage } from '../../utils/error'

export function AboutPage() {
  const [page, setPage] = useState<PageContent | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    const load = async () => {
      try {
        const response = await storefrontService.page('about')
        setPage(response.page)
      } catch (err) {
        setError(getErrorMessage(err, 'Không thể tải trang giới thiệu.'))
      } finally {
        setLoading(false)
      }
    }
    void load()
  }, [])

  if (loading) return <PageLoader />
  if (error) return <div className="rounded-3xl bg-red-50 p-6 text-red-600">{error}</div>

  return (
    <div className="overflow-hidden rounded-[2rem] bg-white shadow-sm">
      {page?.banner_url && (
        <img src={page.banner_url} alt={page.title} className="h-72 w-full object-cover" />
      )}
      <div className="p-8 md:p-12">
        <p className="text-sm font-semibold uppercase tracking-[0.2em] text-blue-600">Giới thiệu</p>
        <h1 className="mt-3 text-4xl font-black text-slate-900">
          {page?.title || 'Về ShoppeDucPhu'}
        </h1>
        <p className="mt-4 text-lg leading-8 text-slate-600">{page?.summary}</p>
        <div className="mt-8 whitespace-pre-line text-sm leading-7 text-slate-600">
          {page?.content}
        </div>
      </div>
    </div>
  )
}
