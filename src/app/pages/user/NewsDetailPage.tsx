import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router'
import type { NewsArticle } from '../../../types'
import { storefrontService } from '../../services/storefront'
import { PageLoader } from '../../components/shared/PageLoader'
import { formatDate } from '../../utils/format'
import { getErrorMessage } from '../../utils/error'

export function NewsDetailPage() {
  const { slug = '' } = useParams()
  const [article, setArticle] = useState<NewsArticle | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    const load = async () => {
      try {
        const response = await storefrontService.newsDetail(slug)
        setArticle(response.article)
      } catch (err) {
        setError(getErrorMessage(err, 'Không thể tải bài viết.'))
      } finally {
        setLoading(false)
      }
    }

    void load()
  }, [slug])

  if (loading) return <PageLoader />
  if (error || !article)
    return (
      <div className="rounded-3xl bg-red-50 p-6 text-red-600">
        {error || 'Không tìm thấy bài viết.'}
      </div>
    )

  return (
    <article className="overflow-hidden rounded-[2rem] bg-white shadow-sm">
      <img
        src={article.thumbnail_url || '/images/placeholder-news.svg'}
        alt={article.title}
        className="h-80 w-full object-cover"
      />
      <div className="p-8 md:p-12">
        <Link to="/news" className="text-sm font-semibold text-blue-600 hover:underline">
          ← Quay lại tin tức
        </Link>
        <p className="mt-4 text-sm text-slate-400">
          {formatDate(article.published_at || article.created_at)}
        </p>
        <h1 className="mt-2 text-4xl font-black text-slate-900">{article.title}</h1>
        <p className="mt-4 text-lg leading-8 text-slate-600">{article.excerpt}</p>
        <div className="mt-8 whitespace-pre-line text-sm leading-7 text-slate-600">
          {article.content}
        </div>
      </div>
    </article>
  )
}
