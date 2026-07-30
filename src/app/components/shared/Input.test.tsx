import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { Input } from './Input'

describe('Input accessibility', () => {
  it('associates its label with the generated input id', () => {
    render(<Input label="Email" />)

    const input = screen.getByRole('textbox', { name: 'Email' })
    expect(input).toHaveAttribute('id')
    expect(screen.getByText('Email')).toHaveAttribute('for', input.id)
  })

  it('announces validation errors without replacing an existing description', () => {
    render(
      <>
        <p id="email-help">Dùng email cá nhân của bạn.</p>
        <Input id="email" label="Email" error="Email không hợp lệ" aria-describedby="email-help" />
      </>
    )

    const input = screen.getByRole('textbox', { name: 'Email' })
    const error = screen.getByRole('alert')
    expect(input).toHaveAttribute('aria-invalid', 'true')
    expect(input).toHaveAttribute('aria-describedby', `email-help ${error.id}`)
    expect(error).toHaveTextContent('Email không hợp lệ')
  })
})
