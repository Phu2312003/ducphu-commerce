import { act, fireEvent, render, screen } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { Banner } from '../../../types'
import { BannerSlider } from './BannerSlider'

const banners: Banner[] = [
  {
    id: '1',
    title: 'Khuyến mãi laptop',
    image_url: '/images/laptop.webp',
    link_url: '/products/laptop',
    is_active: true,
    display_order: 1,
  },
  {
    id: '2',
    title: 'Khuyến mãi điện thoại',
    image_url: '/images/phone.webp',
    link_url: '/products/phone',
    is_active: true,
    display_order: 2,
  },
]

describe('BannerSlider accessibility', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    vi.stubGlobal(
      'matchMedia',
      vi.fn().mockImplementation((query: string) => ({
        matches: query === '(prefers-reduced-motion: reduce)',
        media: query,
        onchange: null,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
        addListener: vi.fn(),
        removeListener: vi.fn(),
        dispatchEvent: vi.fn(),
      }))
    )
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('stops autoplay for reduced motion and removes hidden links from tab order', () => {
    render(<BannerSlider banners={banners} />)
    const slides = screen.getAllByRole('group', { hidden: true })
    const links = screen.getAllByRole('link', { hidden: true })

    expect(screen.getByRole('region', { name: 'Banner khuyến mãi' })).toBeInTheDocument()
    expect(slides[0]).toHaveAttribute('aria-hidden', 'false')
    expect(slides[1]).toHaveAttribute('aria-hidden', 'true')
    expect(links[0]).toHaveAttribute('tabindex', '0')
    expect(links[1]).toHaveAttribute('tabindex', '-1')

    act(() => {
      vi.advanceTimersByTime(6_000)
    })
    expect(slides[0]).toHaveAttribute('aria-hidden', 'false')

    fireEvent.click(screen.getByRole('button', { name: 'Xem banner tiếp theo' }))
    expect(slides[0]).toHaveAttribute('aria-hidden', 'true')
    expect(slides[1]).toHaveAttribute('aria-hidden', 'false')
    expect(links[0]).toHaveAttribute('tabindex', '-1')
    expect(links[1]).toHaveAttribute('tabindex', '0')
  })
})
