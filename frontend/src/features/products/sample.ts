/**
 * Sample product cards for when the API returns no products.
 * This data only shows the layout and never replaces real data.
 *
 * Amounts are US dollars and stay in step with the prices the backend seeders
 * write into `vendor_inventories`, so the offline fallback reads the same as
 * the live storefront. Brand, name and price of each row mirror the
 * `DemoProductSeeder` entry with the same image key - change one, change the other.
 */
import type { ProductImageKey } from './images'

export type SampleProduct = {
  id: number
  name: string
  category: string
  brand: string
  price: number
  oldPrice?: number
  rating: number
  sold: number
  image: ProductImageKey
}

export const SAMPLE_PRODUCTS: SampleProduct[] = [
  { id: 1, name: 'Flagship smartphone 256GB', category: 'mobile', brand: 'Apple', price: 899, oldPrice: 999, rating: 4.8, sold: 214, image: 'iphone' },
  { id: 2, name: 'Mid-range android phone 128GB', category: 'mobile', brand: 'Realme', price: 429, oldPrice: 499, rating: 4.5, sold: 389, image: 'android-phone' },
  { id: 3, name: 'Wireless noise-cancelling over-ear headphones', category: 'mobile', brand: 'Sony', price: 279, oldPrice: 329, rating: 4.6, sold: 981, image: 'headphones-max' },
  { id: 4, name: 'Wireless earbuds with charging case', category: 'mobile', brand: 'JBL', price: 99, oldPrice: 129, rating: 4.4, sold: 1320, image: 'earbuds' },
  { id: 5, name: 'AMOLED smartwatch with heart-rate sensor', category: 'mobile', brand: 'Apple', price: 249, oldPrice: 299, rating: 4.5, sold: 143, image: 'smartwatch' },
  { id: 6, name: 'Magnetic wireless battery pack', category: 'mobile', brand: 'Apple', price: 99, rating: 4.7, sold: 1240, image: 'power-bank' },
  { id: 7, name: '14-inch laptop 16GB RAM 512GB SSD', category: 'laptop', brand: 'Apple', price: 1299, oldPrice: 1449, rating: 4.9, sold: 76, image: 'laptop-pro' },
  { id: 8, name: '15-inch dual-screen creator laptop', category: 'laptop', brand: 'Asus', price: 1799, oldPrice: 1999, rating: 4.7, sold: 38, image: 'laptop-dual' },
  { id: 9, name: '13-inch ultralight laptop 512GB', category: 'laptop', brand: 'Dell', price: 1499, oldPrice: 1649, rating: 4.6, sold: 92, image: 'laptop-ultra' },
  { id: 10, name: '14-inch 2-in-1 convertible with stylus', category: 'laptop', brand: 'Lenovo', price: 899, rating: 4.4, sold: 211, image: 'laptop-flip' },
  { id: 11, name: '8-inch compact tablet 64GB', category: 'laptop', brand: 'Apple', price: 499, oldPrice: 549, rating: 4.5, sold: 164, image: 'tablet-mini' },
  { id: 12, name: '12-inch pen tablet', category: 'laptop', brand: 'Samsung', price: 649, oldPrice: 749, rating: 4.6, sold: 87, image: 'tablet-pen' },
  { id: 13, name: 'Professional blender with glass jar', category: 'home', brand: 'Ninja', price: 89, rating: 4.5, sold: 305, image: 'blender' },
  { id: 14, name: '25L solo microwave oven', category: 'home', brand: 'Panasonic', price: 129, rating: 4.4, sold: 121, image: 'microwave' },
  { id: 15, name: 'Dimmable LED bedside table lamp', category: 'home', brand: 'Philips', price: 59, oldPrice: 79, rating: 4.3, sold: 98, image: 'table-lamp' },
  { id: 16, name: 'Three-seater fabric sofa', category: 'home', brand: 'IKEA', price: 749, oldPrice: 899, rating: 4.7, sold: 34, image: 'sofa' },
  { id: 17, name: 'Ergonomic executive office chair', category: 'home', brand: 'IKEA', price: 259, rating: 4.6, sold: 156, image: 'office-chair' },
  { id: 18, name: 'Ceramic plant pot with drainage tray', category: 'home', brand: 'IKEA', price: 32, rating: 4.8, sold: 423, image: 'plant-pot' },
  { id: 19, name: 'Flannel plaid overshirt', category: 'fashion', brand: 'Zara', price: 69, rating: 4.3, sold: 264, image: 'plaid-shirt' },
  { id: 20, name: 'White casual sneakers', category: 'fashion', brand: 'Reebok', price: 79, rating: 4.6, sold: 718, image: 'sneakers' },
  { id: 21, name: 'Leather high-top sneakers', category: 'fashion', brand: 'Jordan', price: 129, oldPrice: 149, rating: 4.7, sold: 402, image: 'high-top' },
  { id: 22, name: 'Structured leather handbag', category: 'fashion', brand: 'Prada', price: 1190, oldPrice: 1450, rating: 4.5, sold: 187, image: 'handbag' },
  { id: 23, name: 'Polarised UV400 square sunglasses', category: 'fashion', brand: 'Ray-Ban', price: 149, oldPrice: 189, rating: 4.4, sold: 533, image: 'sunglasses' },
  { id: 24, name: 'Chronograph watch with leather strap', category: 'fashion', brand: 'Fossil', price: 149, oldPrice: 189, rating: 4.8, sold: 76, image: 'leather-watch' },
  { id: 25, name: 'Women\'s floral eau de parfum 100ml', category: 'beauty', brand: 'Dior', price: 145, oldPrice: 175, rating: 4.8, sold: 309, image: 'perfume' },
  { id: 26, name: 'Women\'s signature eau de parfum 50ml', category: 'beauty', brand: 'Chanel', price: 155, oldPrice: 190, rating: 4.7, sold: 211, image: 'perfume-noir' },
  { id: 27, name: 'Long-lasting matte lipstick', category: 'beauty', brand: 'MAC', price: 18, rating: 4.5, sold: 1180, image: 'lipstick' },
  { id: 28, name: '16-shade eyeshadow palette', category: 'beauty', brand: 'Maybelline', price: 34, oldPrice: 45, rating: 4.6, sold: 642, image: 'eyeshadow' },
  { id: 29, name: 'Men\'s fast-absorbing body lotion 400ml', category: 'beauty', brand: 'Vaseline', price: 22, rating: 4.4, sold: 905, image: 'body-lotion' },
  { id: 30, name: 'Creamy hydrating body wash', category: 'beauty', brand: 'Olay', price: 16, oldPrice: 21, rating: 4.3, sold: 756, image: 'body-wash' },
  { id: 31, name: 'Official size 7 basketball', category: 'sport', brand: 'Wilson', price: 28, oldPrice: 36, rating: 4.7, sold: 188, image: 'basketball' },
  { id: 32, name: 'Professional tennis racket', category: 'sport', brand: 'Wilson', price: 169, rating: 4.5, sold: 64, image: 'tennis-racket' },
  { id: 33, name: 'Stitched match football size 5', category: 'sport', brand: 'Adidas', price: 39, oldPrice: 49, rating: 4.6, sold: 497, image: 'football' },
  { id: 34, name: 'Indoor volleyball', category: 'sport', brand: 'Mikasa', price: 42, rating: 4.4, sold: 233, image: 'volleyball' },
  { id: 35, name: 'Leather baseball glove 11.5 inch', category: 'sport', brand: 'Rawlings', price: 95, rating: 4.5, sold: 52, image: 'baseball-glove' },
  { id: 36, name: 'English willow cricket bat', category: 'sport', brand: 'SG', price: 189, oldPrice: 229, rating: 4.3, sold: 29, image: 'cricket-bat' },
]
