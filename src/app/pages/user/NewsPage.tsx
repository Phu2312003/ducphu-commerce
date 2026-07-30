import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import type { NewsArticle } from '../../../types'
import { storefrontService } from '../../services/storefront'
import { PageLoader } from '../../components/shared/PageLoader'
import { formatDate } from '../../utils/format'
import { getErrorMessage } from '../../utils/error'

export function NewsPage() {
  const [articles, setArticles] = useState<NewsArticle[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    const load = async () => {
      try {
        const response = await storefrontService.news()
        setArticles(response.items)
      } catch (err) {
        setError(getErrorMessage(err, 'Không thể tải danh sách tin tức.'))
      } finally {
        setLoading(false)
      }
    }

    void load()
  }, [])

  if (loading) return <PageLoader />
  if (error) return <div className="rounded-3xl bg-red-50 p-6 text-red-600">{error}</div>

  return (
    <div>
      <h1 className="mb-6 text-3xl font-bold text-slate-900">Tin tức và cập nhật</h1>
      <div className="grid gap-6 lg:grid-cols-3">
        {articles.map((article) => (
          <Link
            key={article.id}
            to={`/news/${article.slug}`}
            className="overflow-hidden rounded-[2rem] bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-xl"
          >
            <img
              src={article.thumbnail_url || '/images/placeholder-news.svg'}
              alt={article.title}
              className="h-56 w-full object-cover"
            />
            <div className="p-6">
              <p className="text-sm text-slate-400">
                {formatDate(article.published_at || article.created_at)}
              </p>
              <h2 className="mt-2 text-2xl font-bold text-slate-900">{article.title}</h2>
              <p className="mt-3 line-clamp-3 text-sm leading-6 text-slate-600">
                {article.excerpt}
              </p>
            </div>
          </Link>
        ))}
      </div>
    </div>
  )
}
