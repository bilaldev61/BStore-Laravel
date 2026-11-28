import { lazy, Suspense } from 'react'
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom'
import { RequireAuth } from './components/layout/require-auth'
import { AuthProvider } from './features/auth/auth-provider'
import { CartProvider } from './features/cart/cart-provider'
import { WishlistProvider } from './features/wishlist/wishlist-provider'
import { HomePage } from './features/home/home-page'
import { MarketplaceLayout } from './layouts/marketplace-layout'

const NotFoundPage = lazy(() => import('./app/not-found-page').then((module) => ({ default: module.NotFoundPage })))
const AccountAddressesPage = lazy(() => import('./features/account/account-addresses-page').then((module) => ({ default: module.AccountAddressesPage })))
const AccountLayout = lazy(() => import('./features/account/account-layout').then((module) => ({ default: module.AccountLayout })))
const AccountOverviewPage = lazy(() => import('./features/account/account-overview-page').then((module) => ({ default: module.AccountOverviewPage })))
const AccountPasswordPage = lazy(() => import('./features/account/account-password-page').then((module) => ({ default: module.AccountPasswordPage })))
const AdminRedirectPage = lazy(() => import('./app/admin-redirect-page').then((module) => ({ default: module.AdminRedirectPage })))
const LoginPage = lazy(() => import('./features/auth/login-page').then((module) => ({ default: module.LoginPage })))
const RegisterPage = lazy(() => import('./features/auth/register-page').then((module) => ({ default: module.RegisterPage })))
const CartPage = lazy(() => import('./features/cart/cart-page').then((module) => ({ default: module.CartPage })))
const OrderDetailPage = lazy(() => import('./features/orders/order-detail-page').then((module) => ({ default: module.OrderDetailPage })))
const OrdersPage = lazy(() => import('./features/orders/orders-page').then((module) => ({ default: module.OrdersPage })))
const CheckoutPage = lazy(() => import('./features/orders/checkout-page').then((module) => ({ default: module.CheckoutPage })))
const PaymentPage = lazy(() => import('./features/payments/payment-page').then((module) => ({ default: module.PaymentPage })))
const ProductDetailPage = lazy(() => import('./features/products/product-detail-page').then((module) => ({ default: module.ProductDetailPage })))
const WishlistPage = lazy(() => import('./features/wishlist/wishlist-page').then((module) => ({ default: module.WishlistPage })))
const AboutPage = lazy(() => import('./features/site/about-page').then((module) => ({ default: module.AboutPage })))
const ContactPage = lazy(() => import('./features/site/contact-page').then((module) => ({ default: module.ContactPage })))

function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <CartProvider>
          <WishlistProvider>
          <Suspense fallback={<p className="px-4 py-16 text-center text-sm text-fg-muted">Loading…</p>}>
          <Routes>
            <Route element={<MarketplaceLayout />}>
              <Route path="/" element={<HomePage />} />
              <Route path="/products" element={<HomePage />} />
              <Route path="/products/:slug" element={<ProductDetailPage />} />
              <Route path="/cart" element={<CartPage />} />
              <Route path="/wishlist" element={<WishlistPage />} />
              <Route path="/login" element={<LoginPage />} />
              <Route path="/register" element={<RegisterPage />} />
              <Route path="/about-us" element={<AboutPage />} />
              <Route path="/contacts" element={<ContactPage />} />
              <Route element={<RequireAuth />}>
                <Route path="/checkout" element={<CheckoutPage />} />
                <Route path="/account" element={<AccountLayout />}>
                  <Route index element={<AccountOverviewPage />} />
                  <Route path="orders" element={<OrdersPage embedded />} />
                  <Route path="addresses" element={<AccountAddressesPage />} />
                  <Route path="password" element={<AccountPasswordPage />} />
                </Route>
                <Route path="/orders" element={<OrdersPage />} />
                <Route path="/orders/:id" element={<OrderDetailPage />} />
                <Route path="/orders/:orderId/pay" element={<PaymentPage />} />
              </Route>
              {/* The panel is served by the backend, so this is a hand-off and not a guard. */}
              <Route path="/admin/*" element={<AdminRedirectPage />} />
              <Route path="/404" element={<NotFoundPage />} />
              <Route path="*" element={<Navigate to="/404" replace />} />
            </Route>
          </Routes>
          </Suspense>
        </WishlistProvider>
        </CartProvider>
      </AuthProvider>
    </BrowserRouter>
  )
}

export default App
