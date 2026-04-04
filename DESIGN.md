# Design System — Phoenix

Стиль вдохновлён Linear, Vercel, Notion: чистый, тихий, профессиональный.
Никакого шума — только нужное.

---

## Философия

- **Меньше — лучше.** Каждый элемент должен зарабатывать своё место.
- **Контент — герой.** UI уходит в тень, данные выходят вперёд.
- **Тихая уверенность.** Никаких агрессивных цветов, теней, анимаций ради анимаций.
- **Плотность по умолчанию средняя** — не слишком разреженно, не слишком тесно.

---

## Цвета

### Light

| Токен | Hex | Применение |
|---|---|---|
| `--bg` | `#ffffff` | Фон страницы |
| `--bg-subtle` | `#f7f7f7` | Фон панелей, таблиц header |
| `--bg-hover` | `#f0f0f0` | Hover на строках |
| `--border` | `#e5e5e5` | Границы, разделители |
| `--border-strong` | `#d0d0d0` | Акцентные границы |
| `--text` | `#111111` | Основной текст |
| `--text-secondary` | `#6b6b6b` | Подписи, мета-информация |
| `--text-tertiary` | `#aaaaaa` | Плейсхолдеры, disabled |
| `--accent` | `#0070f3` | CTA, ссылки, фокус |
| `--accent-hover` | `#005dd1` | Hover на accent |

### Dark

| Токен | Hex | Применение |
|---|---|---|
| `--bg` | `#111111` | Фон страницы |
| `--bg-subtle` | `#1a1a1a` | Фон панелей |
| `--bg-hover` | `#222222` | Hover на строках |
| `--border` | `#2a2a2a` | Границы |
| `--border-strong` | `#3a3a3a` | Акцентные границы |
| `--text` | `#eeeeee` | Основной текст |
| `--text-secondary` | `#888888` | Подписи |
| `--text-tertiary` | `#555555` | Плейсхолдеры |
| `--accent` | `#3b9eff` | CTA, ссылки, фокус |
| `--accent-hover` | `#5aadff` | Hover на accent |

### Статусные цвета (семантические, одинаковы в обеих темах)

| Статус | Bg | Text |
|---|---|---|
| queued | `#fefce8` / `#2a2500` | `#854d0e` / `#fbbf24` |
| processing | `#eff6ff` / `#0a1929` | `#1d4ed8` / `#60a5fa` |
| active | `#f0fdf4` / `#0a1f0e` | `#166534` / `#4ade80` |
| failed | `#fef2f2` / `#1f0a0a` | `#991b1b` / `#f87171` |
| archived | `--bg-subtle` | `--text-tertiary` |

---

## Типографика

```
font-family: 'Inter', system-ui, -apple-system, sans-serif;
```

| Роль | Size | Weight | Line-height |
|---|---|---|---|
| Заголовок страницы | 20px | 600 | 1.3 |
| Заголовок секции | 14px | 600 | 1.4 |
| Основной текст | 13px | 400 | 1.5 |
| Мета / подпись | 12px | 400 | 1.4 |
| Badge / label | 11px | 500 | 1 |

---

## Отступы

```
--space-1: 4px
--space-2: 8px
--space-3: 12px
--space-4: 16px
--space-5: 24px
--space-6: 32px
--space-7: 48px
```

Внутренний padding у ячеек таблицы: `6px 12px`
Padding страницы: `24px 32px`
Gap между секциями: `32px`

---

## Скругления

```
--radius-sm: 4px    — badges, chips
--radius-md: 6px    — кнопки, инпуты
--radius-lg: 8px    — карточки, дропдауны
--radius-xl: 12px   — модалки, большие панели
```

---

## Тени

Используются минимально. Только для floating-элементов (dropdown, toast, modal).

```
--shadow-sm: 0 1px 3px rgba(0,0,0,0.08), 0 1px 2px rgba(0,0,0,0.05);
--shadow-md: 0 4px 12px rgba(0,0,0,0.10), 0 2px 4px rgba(0,0,0,0.06);
```

В тёмной теме opacity увеличивается до `0.25` / `0.18`.

---

## Кнопки

### Primary
```
bg: --accent
text: white
border: none
padding: 6px 14px
radius: --radius-md
font: 13px / 500
hover: --accent-hover (без изменения размера)
```

### Ghost (иконки, действия)
```
bg: transparent
text: --text-tertiary
hover: text → --text, bg → --bg-hover
border: none
padding: 4px
transition: color 0.15s, background 0.15s
```

### Danger ghost
```
аналогично Ghost, hover: text → #dc2626 (light) / #f87171 (dark)
```

---

## Таблицы

- Заголовок: `--bg-subtle`, font 11px / 500 / uppercase / letter-spacing 0.05em / `--text-secondary`
- Строка: border-bottom `--border`
- Hover строки: `--bg-hover`
- Нет border у ячеек по бокам — только горизонтальные разделители

---

## Badges / статусы

```
padding: 2px 7px
border-radius: --radius-sm
font: 11px / 500
border: 1px solid transparent
```

Используют цвет фона и текста из таблицы статусов выше.

---

## Инпуты и drag-zone

```
border: 1px solid --border
border-radius: --radius-md
bg: --bg
color: --text
padding: 6px 10px
font: 13px
focus: border-color --accent, outline: none
```

Drag-zone:
```
border: 1.5px dashed --border-strong
border-radius: --radius-lg
bg: --bg-subtle
transition: border-color 0.15s, background 0.15s
drag-over: border-color --accent, bg tinted
```

---

## Toast / уведомления

```
position: fixed, top: 16px, right: 16px
padding: 10px 16px
border-radius: --radius-lg
font: 13px / 500
shadow: --shadow-md
max-width: 320px
```

Варианты: success (green tint), error (red tint), neutral (`--bg-subtle`)

---

## Анимации

Принцип: **functional only** — анимируем только если это помогает понять что произошло.

```
transition: 0.15s ease   — цвет, фон, граница
transition: 0.2s ease    — появление/скрытие элементов (opacity + translateY(4px))
```

Спиннер загрузки: `rotate` 0.7s linear infinite, цвет `--text-tertiary`.

---

## Темы

Переключение через `class="dark"` на `<html>`.
Все токены — CSS custom properties, переопределяются в `:root` и `.dark`.

```css
:root { --bg: #ffffff; /* ... */ }
.dark { --bg: #111111; /* ... */ }
```

Иконка переключения: луна / солнце, ghost-кнопка в хедере.
Тема сохраняется в `localStorage`.
