import { ArrowUpRight, Github } from 'lucide-react'
import { Link } from 'react-router'
import { BannerSlider } from '../../components/user/BannerSlider'
import { ProductCard } from '../../components/user/ProductCard'
import { useSite } from '../../../contexts/SiteContext'
import { PageLoader } from '../../components/shared/PageLoader'
import { developerProfile } from '../../data/developerProfile'

const productCommitments = [
  {
    title: 'Chính hãng',
    description: 'Sản phẩm rõ nguồn gốc, thông tin minh bạch trước khi mua.',
  },
  {
    title: 'Bảo hành rõ ràng',
    description: 'Chính sách bảo hành theo từng dòng sản phẩm và thương hiệu.',
  },
  {
    title: 'Đổi trả 7 ngày',
    description: 'Hỗ trợ đổi trả nhanh khi sản phẩm phát sinh lỗi kỹ thuật.',
  },
  {
    title: 'Tư vấn đúng nhu cầu',
    description: 'Gợi ý cấu hình, phụ kiện và mức giá phù hợp cách bạn sử dụng.',
  },
]

export function HomePage() {
  const { bootstrap, loading, error } = useSite()

  if (loading && !bootstrap) {
    return <PageLoader />
  }

  if (error && !bootstrap) {
    return <div className="rounded-3xl bg-red-50 p-6 text-red-600">{error}</div>
  }

  const banners = bootstrap?.banners.filter((banner) => banner.is_active) || []
  const categories = bootstrap?.categories.filter((category) => category.is_active) || []
  const featuredProducts = bootstrap?.featured_products || []
  const latestNews = bootstrap?.latest_news || []

  return (
    <div className="space-y-14">
      <section className="grid items-stretch gap-6 lg:grid-cols-[minmax(0,1.08fr)_minmax(360px,0.78fr)]">
        <div className="min-w-0 lg:h-full">
          <BannerSlider banners={banners} />
        </div>

        <div className="flex min-h-[360px] flex-col rounded-[2rem] bg-slate-950 p-7 text-white shadow-xl md:p-8 lg:min-h-[420px]">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.32em] text-blue-200">
              Cam kết sản phẩm
            </p>
            <h1 className="mt-5 text-4xl font-black leading-tight">
              Chính hãng, rõ nguồn gốc, bảo hành minh bạch.
            </h1>
            <p className="mt-4 text-sm leading-7 text-slate-300">
              Chúng tôi tập trung vào thiết bị công nghệ đáng tin cậy, giá bán rõ ràng và hỗ trợ sau
              mua để bạn yên tâm chọn sản phẩm phù hợp.
            </p>
          </div>

          <div className="mt-7 grid gap-3 sm:grid-cols-2">
            {productCommitments.map((commitment) => (
              <div
                key={commitment.title}
                className="rounded-2xl border border-white/10 bg-white/[0.04] p-4"
              >
                <h3 className="text-sm font-bold text-white">{commitment.title}</h3>
                <p className="mt-2 text-xs leading-5 text-slate-400">{commitment.description}</p>
              </div>
            ))}
          </div>

          <div className="mt-7 flex flex-wrap gap-3">
            <Link
              to="/products"
              className="rounded-2xl bg-blue-500 px-5 py-3 text-sm font-semibold text-white hover:bg-blue-400"
            >
              Khám phá sản phẩm
            </Link>
            <Link
              to="/contact"
              className="rounded-2xl border border-slate-700 px-5 py-3 text-sm font-semibold text-slate-200 hover:bg-slate-900"
            >
              Tư vấn mua hàng
            </Link>
          </div>
        </div>
      </section>

      <section>
        <div className="mb-6 flex items-center justify-between">
          <div>
            <p className="text-sm font-semibold uppercase tracking-[0.2em] text-blue-600">
              Danh mục
            </p>
            <h2 className="text-3xl font-bold text-slate-900">Nhóm ngành hàng nổi bật</h2>
          </div>
          <Link to="/products" className="text-sm font-semibold text-blue-600 hover:underline">
            Xem toàn bộ
          </Link>
        </div>

        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {categories.map((category) => (
            <Link
              key={category.id}
              to={`/products?category=${category.slug}`}
              className="group overflow-hidden rounded-[2rem] bg-white shadow-sm"
            >
              <div className="overflow-hidden">
                <img
                  src={category.image_url || '/images/placeholder-category.svg'}
                  alt={category.name}
                  className="h-40 w-full object-cover transition duration-500 group-hover:scale-105"
                />
              </div>
              <div className="p-5">
                <h3 className="text-lg font-semibold text-slate-900 transition group-hover:text-blue-600">
                  {category.name}
                </h3>
                <p className="mt-2 text-sm text-slate-500">{category.description}</p>
              </div>
            </Link>
          ))}
        </div>
      </section>

      <section>
        <div className="mb-6 flex items-end justify-between gap-4">
          <div>
            <p className="text-sm font-semibold uppercase tracking-[0.2em] text-blue-600">
              Gợi ý cho bạn
            </p>
            <h2 className="text-3xl font-bold text-slate-900">Sản phẩm nổi bật</h2>
          </div>
          <Link to="/products" className="text-sm font-semibold text-blue-600 hover:underline">
            Mua sắm ngay
          </Link>
        </div>

        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          {featuredProducts.map((product) => (
            <ProductCard key={product.id} product={product} />
          ))}
        </div>
      </section>

      <section
        aria-labelledby="developer-heading"
        className="relative overflow-hidden rounded-[2rem] bg-slate-950 px-7 py-10 text-white shadow-xl md:px-10 lg:px-12 lg:py-12"
      >
        <div aria-hidden="true" className="absolute inset-y-0 right-0 w-1/3 bg-blue-600/10" />
        <div className="relative grid gap-10 lg:grid-cols-[minmax(0,1.2fr)_minmax(280px,0.8fr)] lg:items-end">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.3em] text-blue-300">
              Người phát triển dự án
            </p>
            <h2 id="developer-heading" className="mt-4 text-4xl font-black md:text-5xl">
              {developerProfile.name}
            </h2>
            <p className="mt-2 text-lg font-semibold text-blue-300">{developerProfile.title}</p>
            <p className="mt-5 max-w-3xl text-sm leading-7 text-slate-300 md:text-base">
              {developerProfile.summary}
            </p>
            <div className="mt-7 flex flex-wrap gap-3">
              <Link
                to="/about"
                className="inline-flex items-center gap-2 rounded-2xl bg-blue-600 px-5 py-3 text-sm font-semibold text-white transition hover:-translate-y-0.5 hover:bg-blue-500"
              >
                Xem hồ sơ tác giả <ArrowUpRight className="h-4 w-4" />
              </Link>
              <a
                href={developerProfile.githubUrl}
                target="_blank"
                rel="noreferrer"
                className="inline-flex items-center gap-2 rounded-2xl border border-slate-700 px-5 py-3 text-sm font-semibold text-slate-100 transition hover:-translate-y-0.5 hover:border-slate-500 hover:bg-slate-900"
              >
                <Github className="h-4 w-4" /> GitHub
              </a>
            </div>
          </div>

          <div className="border-t border-white/10 pt-6 lg:border-l lg:border-t-0 lg:pl-8 lg:pt-0">
            <p className="text-xs font-semibold uppercase tracking-[0.24em] text-slate-400">
              Năng lực thể hiện trong dự án
            </p>
            <div className="mt-4 divide-y divide-white/10 text-sm text-slate-300">
              {developerProfile.projectProof.map((item) => (
                <p key={item} className="py-3 first:pt-0 last:pb-0">
                  {item}
                </p>
              ))}
            </div>
          </div>
        </div>
      </section>

      <section>
        <div className="mb-6 flex items-center justify-between">
          <div>
            <p className="text-sm font-semibold uppercase tracking-[0.2em] text-blue-600">
              Tin tức
            </p>
            <h2 className="text-3xl font-bold text-slate-900">Bài viết mới nhất</h2>
          </div>
          <Link to="/news" className="text-sm font-semibold text-blue-600 hover:underline">
            Xem tất cả
          </Link>
        </div>

        <div className="grid gap-4 lg:grid-cols-3">
          {latestNews.map((article) => (
            <Link
              key={article.id}
              to={`/news/${article.slug}`}
              className="overflow-hidden rounded-[2rem] bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-xl"
            >
              <img
                src={article.thumbnail_url || '/images/placeholder-news.svg'}
                alt={article.title}
                className="h-52 w-full object-cover"
              />
              <div className="p-6">
                <h3 className="text-xl font-semibold text-slate-900">{article.title}</h3>
                <p className="mt-3 line-clamp-3 text-sm leading-6 text-slate-600">
                  {article.excerpt}
                </p>
              </div>
            </Link>
          ))}
        </div>
      </section>
    </div>
  )
}
