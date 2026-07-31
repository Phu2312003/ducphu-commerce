import { expect, test, type Page, type Route } from '@playwright/test'

const category = {
  id: 'category-1',
  name: 'Laptop',
  slug: 'laptop',
  description: 'Laptop dành cho học tập và công việc.',
  image_url: '/images/placeholder-category.svg',
  is_active: true,
  display_order: 1,
}

const product = {
  id: 'product-1',
  category_id: category.id,
  name: 'Laptop Portfolio Pro',
  slug: 'laptop-portfolio-pro',
  sku: 'E2E-001',
  short_description: 'Sản phẩm giả lập dành riêng cho kiểm thử.',
  description: 'Dữ liệu này không được gửi đến hệ thống production.',
  price: 24_990_000,
  compare_at_price: 26_990_000,
  stock: 8,
  images: ['/images/placeholder-product.svg'],
  is_featured: true,
  is_active: true,
  status: 'published',
  created_at: '2026-07-30T00:00:00Z',
  category: {
    id: category.id,
    name: category.name,
    slug: category.slug,
  },
}

const bootstrap = {
  settings: {
    site_name: 'DucPhu Commerce',
    site_description: 'Full-stack ecommerce portfolio.',
    contact_email: 'demo@example.test',
  },
  banners: [
    {
      id: 'banner-1',
      title: 'DucPhu Commerce demo',
      image_url: '/images/placeholder-product.svg',
      is_active: true,
      display_order: 1,
    },
  ],
  categories: [category],
  featured_products: [product],
  latest_news: [
    {
      id: 'news-1',
      title: 'Bài viết demo',
      slug: 'bai-viet-demo',
      excerpt: 'Nội dung giả lập cho smoke test.',
      thumbnail_url: '/images/placeholder-news.svg',
      status: 'published',
      published_at: '2026-07-30T00:00:00Z',
    },
  ],
  about_page: null,
  contact_page: null,
}

type MockState = {
  loginBodies: unknown[]
  adminAuthorizationHeaders: string[]
}

function json(route: Route, data: unknown, status = 200) {
  return route.fulfill({
    status,
    contentType: 'application/json; charset=utf-8',
    body: JSON.stringify({
      success: status >= 200 && status < 300,
      message: status >= 200 && status < 300 ? 'OK' : 'Not found in E2E mock',
      data,
    }),
  })
}

async function installApiMocks(page: Page): Promise<MockState> {
  const state: MockState = {
    loginBodies: [],
    adminAuthorizationHeaders: [],
  }

  await page.route('**/api/v1/**', async (route) => {
    const request = route.request()
    const url = new URL(request.url())
    const path = url.pathname.replace(/^\/api\/v1/, '')

    if (request.method() === 'GET' && path === '/bootstrap') {
      await json(route, bootstrap)
      return
    }

    if (request.method() === 'GET' && path === '/products') {
      await json(route, { items: [product], meta: { total: 1 } })
      return
    }

    if (request.method() === 'GET' && path === `/products/${product.slug}`) {
      await json(route, { product, related_products: [] })
      return
    }

    if (request.method() === 'POST' && path === '/auth/login') {
      state.loginBodies.push(request.postDataJSON())
      await json(route, {
        token: 'e2e-admin-token',
        expires_in: 3600,
        user: {
          id: 'admin-1',
          email: 'portfolio-admin@example.test',
          full_name: 'Portfolio Admin',
          role: 'admin',
          is_active: true,
        },
      })
      return
    }

    if (request.method() === 'GET' && path === '/admin/dashboard') {
      state.adminAuthorizationHeaders.push(request.headers().authorization || '')
      await json(route, {
        overview: {
          total_revenue: 45_000_000,
          total_orders: 12,
          total_products: 8,
          low_stock_count: 0,
          total_users: 5,
          recent_orders: [],
          low_stock_products: [],
        },
      })
      return
    }

    await json(route, {}, 404)
  })

  return state
}

test('storefront renders, navigates to the catalog, and keeps a guest cart locally', async ({
  page,
}) => {
  await installApiMocks(page)

  await page.goto('/')

  await expect(
    page.getByRole('heading', {
      name: 'Chính hãng, rõ nguồn gốc, bảo hành minh bạch.',
    })
  ).toBeVisible()
  await expect(page.getByText(product.name)).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Lương Đức Phú' })).toBeVisible()
  await expect(page.getByRole('link', { name: /Xem hồ sơ tác giả/ })).toHaveAttribute(
    'href',
    '/about'
  )

  await page.getByRole('link', { name: 'Sản phẩm', exact: true }).click()

  await expect(page).toHaveURL(/\/products$/)
  await expect(page.getByRole('heading', { name: 'Danh sách sản phẩm' })).toBeVisible()
  await expect(page.getByText(product.name)).toBeVisible()

  await page.getByRole('button', { name: 'Thêm vào giỏ' }).click()

  const cartLink = page.getByRole('link', { name: 'Giỏ hàng, 1 sản phẩm' })
  await expect(cartLink).toBeVisible()
  await cartLink.focus()
  await cartLink.press('Enter')

  await expect(page).toHaveURL(/\/cart$/)
  await expect(page.getByRole('heading', { name: 'Giỏ hàng của bạn' })).toBeVisible()
  await expect(page.getByText(product.name)).toBeVisible()
  await expect(page.getByText('24.990.000đ').first()).toBeVisible()
})

test('admin login is keyboard accessible and opens a mocked dashboard', async ({ page }) => {
  const mockState = await installApiMocks(page)

  await page.goto('/admin/login')

  await expect(page.getByRole('heading', { name: 'Đăng nhập quản trị' })).toBeVisible()

  const emailInput = page.getByLabel('Email admin')
  const passwordInput = page.getByLabel('Mật khẩu')
  const submitButton = page.getByRole('button', { name: 'Đăng nhập admin' })

  await emailInput.focus()
  await expect(emailInput).toBeFocused()
  await page.keyboard.press('Tab')
  await expect(passwordInput).toBeFocused()
  await page.keyboard.press('Tab')
  await expect(submitButton).toBeFocused()

  await emailInput.fill('portfolio-admin@example.test')
  await passwordInput.fill('e2e-password')
  await submitButton.click()

  await expect(page).toHaveURL(/\/admin$/)
  await expect(page.getByRole('heading', { name: 'Dashboard' })).toBeVisible()
  await expect(page.getByText('Tổng doanh thu')).toBeVisible()
  await expect(page.getByText('45.000.000đ')).toBeVisible()

  expect(mockState.loginBodies).toEqual([
    {
      email: 'portfolio-admin@example.test',
      password: 'e2e-password',
    },
  ])
  expect(mockState.adminAuthorizationHeaders).toEqual(['Bearer e2e-admin-token'])
})
