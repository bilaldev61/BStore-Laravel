import {
  Armchair,
  Dumbbell,
  Laptop,
  Shirt,
  Smartphone,
  Sparkles,
  type LucideIcon,
} from 'lucide-react'
import { CATEGORY_COVER, imagePath } from '../products/images'

export type CategoryItem = {
  slug: string
  name: string
  image: string[]
  icon: LucideIcon
  color: string
  tint: string
}

export const CATEGORIES: CategoryItem[] = [
  { slug: 'mobile', name: 'Mobile & Gadgets', image: [imagePath(CATEGORY_COVER.mobile)], icon: Smartphone, color: '14, 143, 209', tint: 'text-info' },
  { slug: 'laptop', name: 'Laptops & Computers', image: [imagePath(CATEGORY_COVER.laptop)], icon: Laptop, color: '79, 70, 229', tint: 'text-brand' },
  { slug: 'home', name: 'Home & Kitchen', image: [imagePath(CATEGORY_COVER.home)], icon: Armchair, color: '217, 138, 11', tint: 'text-warning' },
  { slug: 'fashion', name: 'Fashion & Apparel', image: [imagePath(CATEGORY_COVER.fashion)], icon: Shirt, color: '255, 90, 54', tint: 'text-accent' },
  { slug: 'beauty', name: 'Beauty & Health', image: [imagePath(CATEGORY_COVER.beauty)], icon: Sparkles, color: '224, 54, 78', tint: 'text-danger' },
  { slug: 'sport', name: 'Sports & Travel', image: [imagePath(CATEGORY_COVER.sport)], icon: Dumbbell, color: '18, 160, 92', tint: 'text-success' },
]

export const categoryBySlug = (slug: string) => CATEGORIES.find((item) => item.slug === slug)
