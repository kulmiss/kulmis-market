// Imported first in main.tsx (imports run in order, before any form schema is made).
// Forms check input with zod. Its "faster code" test calls Function(''), which our
// Content-Security-Policy blocks (no eval): Firefox printed that as an error on every page.
import { z } from 'zod'

z.config({ jitless: true })
