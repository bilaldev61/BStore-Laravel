import type { ProductImageKey } from '../products/images'

export type Banner = {
  id: string
  eyebrow: string
  title: string
  text: string
  cta: string
  to: string
  images: ProductImageKey[]
  /**
   * The shot a phone shows, when it should differ from the desktop lead. Phones
   * display exactly one image, so this decides the mobile artwork without
   * reordering the desktop composition.
   */
  phone?: ProductImageKey
  gradient: string
}

export const BANNERS: Banner[] = [
  {
    id: 'cameras',
    eyebrow: 'Cameras & Photography',
    title: 'Cameras for every kind of shot',
    text: 'From instant and action cameras to pro full-frame bodies — all in one place.',
    cta: 'Browse cameras',
    to: '/products?category=cameras',
    images: ['instant-cam', 'action-4k', 'd850'],
    gradient: 'linear-gradient(120deg, #1e1b4b 0%, #4f46e5 55%, #818cf8 100%)',
  },
  {
    id: 'laptop',
    eyebrow: 'Laptops & Computers',
    title: 'Laptops for work, gaming and creativity',
    text: 'A wide range of laptops and tablets with full specifications.',
    cta: 'Browse laptops',
    to: '/products?category=laptop',
    images: ['laptop-pro', 'tablet-pen'],
    gradient: 'linear-gradient(120deg, #0c4a6e 0%, #0e8fd1 60%, #67c8f0 100%)',
  },
  {
    id: 'fashion',
    eyebrow: 'Fashion & Apparel',
    title: 'Pick your own style',
    text: 'Shoes, bags, glasses and everyday clothing.',
    cta: 'Browse fashion',
    to: '/products?category=fashion',
    images: ['sneakers', 'handbag', 'sunglasses'],
    gradient: 'linear-gradient(120deg, #9a2a10 0%, #ff5a36 60%, #ffa38e 100%)',
  },
  {
    id: 'home',
    eyebrow: 'Home & Kitchen',
    title: 'A more comfortable home',
    text: 'Furniture, lighting and kitchenware for every taste.',
    cta: 'Browse home & kitchen',
    to: '/products?category=home',
    images: ['sofa', 'table-lamp', 'blender'],
    // A sofa seen from the front reads as a flat brown block at phone size, so
    // the lamp stands in for it there while the desktop keeps the sofa leading.
    phone: 'table-lamp',
    gradient: 'linear-gradient(120deg, #7a4a05 0%, #d98a0b 60%, #f4c26b 100%)',
  },
  {
    id: 'sport',
    eyebrow: 'Sports & Travel',
    title: 'Sports gear for every discipline',
    text: 'Balls, rackets and the equipment you need.',
    cta: 'Browse sports gear',
    to: '/products?category=sport',
    images: ['basketball', 'tennis-racket', 'football'],
    gradient: 'linear-gradient(120deg, #064e2f 0%, #12a05c 60%, #6fd8a4 100%)',
  },
]
