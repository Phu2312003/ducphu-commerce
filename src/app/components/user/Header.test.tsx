import { fireEvent, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { describe, expect, it, vi } from 'vitest'
import { Header } from './Header'

const mocks = vi.hoisted(() => ({
  logout: vi.fn(),
}))

vi.mock('../../../contexts/AuthContext', () => ({
  useAuth: () => ({
    user: {
      id: '1',
      email: 'candidate@example.com',
      full_name: 'Duc Phu',
      role: 'user',
    },
    logout: mocks.logout,
  }),
}))

vi.mock('../../../contexts/CartContext', () => ({
  useCart: () => ({ itemCount: 2 }),
}))

vi.mock('../../../contexts/SiteContext', () => ({
  useSite: () => ({
    bootstrap: {
      settings: { site_name: 'DucPhu Commerce' },
      categories: [],
    },
  }),
}))

describe('Header menus', () => {
  it('exposes menu state and closes the mobile menu on an outside pointer event', async () => {
    const user = userEvent.setup()
    render(
      <MemoryRouter>
        <Header />
      </MemoryRouter>
    )
    const toggle = screen.getByRole('button', { name: 'Mở menu điều hướng' })

    expect(toggle).toHaveAttribute('aria-expanded', 'false')
    await user.click(toggle)

    expect(toggle).toHaveAttribute('aria-expanded', 'true')
    expect(
      screen.getByRole('navigation', { name: 'Điều hướng trên thiết bị di động' })
    ).toHaveAttribute('id', toggle.getAttribute('aria-controls'))

    fireEvent.pointerDown(document.body)

    expect(toggle).toHaveAttribute('aria-expanded', 'false')
    expect(
      screen.queryByRole('navigation', { name: 'Điều hướng trên thiết bị di động' })
    ).not.toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Giỏ hàng, 2 sản phẩm' })).toBeInTheDocument()
  })

  it('closes the account menu with Escape and restores trigger focus', async () => {
    const user = userEvent.setup()
    render(
      <MemoryRouter>
        <Header />
      </MemoryRouter>
    )
    const toggle = screen.getByRole('button', { name: 'Menu tài khoản của Duc Phu' })

    await user.click(toggle)
    expect(toggle).toHaveAttribute('aria-expanded', 'true')
    expect(screen.getByRole('menu')).toHaveAttribute('id', toggle.getAttribute('aria-controls'))

    await user.keyboard('{Escape}')

    expect(toggle).toHaveAttribute('aria-expanded', 'false')
    expect(screen.queryByRole('menu')).not.toBeInTheDocument()
    expect(toggle).toHaveFocus()
  })
})
