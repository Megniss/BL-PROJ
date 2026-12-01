import { test, expect } from '@playwright/test'
import { loginAndWait, logout } from './helpers.js'

// Edgars piedāvā Kaiju pret Zanes Faustu
async function sendRequest(page) {
  await loginAndWait(page, 'edgars@e2e.test')
  await page.goto('/browse?search=Fausts')
  await page.locator('.book-card:not(.skeleton-card)').first().click()
  await page.locator('.copy-row', { hasText: 'Zane Ozoliņa' }).locator('.btn-swap').click()
  await page.locator('.swap-book-option', { hasText: 'Kaija' }).click()
  await page.getByRole('button', { name: 'Send Request' }).click()
  await expect(page.getByText('Request Sent!')).toBeVisible()
}

// zanes saņemtais pieprasījums dashboardā
function incoming(page) {
  return page.locator('.card', { hasText: 'Edgars Kalns' }).filter({ has: page.getByRole('button', { name: 'Accept' }) })
}

test('iesniedzējs var atcelt pieprasījumu', async ({ page }) => {
  await sendRequest(page)
  await page.goto('/dashboard')

  const sent = page.locator('.card').filter({ hasText: 'Fausts' }).filter({ has: page.locator('.tag') })
  await expect(sent.locator('.tag')).toContainText('pending')
  page.once('dialog', d => d.accept())
  await sent.getByRole('button', { name: '✕ Cancel' }).click()

  // pieprasījums pazūd, piedāvātā grāmata atkal pieejama
  await expect(sent).toHaveCount(0)
  await expect(page.locator('.book-card', { hasText: 'Kaija' })).toContainText('Available')

  // īpašniekam pieprasījums vairs nav redzams
  await logout(page)
  await loginAndWait(page, 'zane@e2e.test')
  await expect(page.locator('.book-card', { hasText: 'Fausts' })).toBeVisible()
  await expect(incoming(page)).toHaveCount(0)
})

test('īpašnieks var noraidīt pieprasījumu', async ({ page }) => {
  await sendRequest(page)

  await logout(page)
  await loginAndWait(page, 'zane@e2e.test')
  await incoming(page).getByRole('button', { name: 'Decline' }).click()
  await expect(incoming(page)).toHaveCount(0)

  // zanei grāmata paliek
  await expect(page.locator('.book-card', { hasText: 'Fausts' })).toBeVisible()
})

// edgars nezina ko piedāvāt - ļauj īpašniekam izvēlēties
async function sendOpenRequest(page, search, owner) {
  await loginAndWait(page, 'edgars@e2e.test')
  await page.goto('/browse?search=' + search)
  await page.locator('.book-card:not(.skeleton-card)').first().click()
  await page.locator('.copy-row', { hasText: owner }).locator('.btn-swap').click()
  await page.getByTestId('swap-let-choose').click()
  await page.getByRole('button', { name: 'Send Request' }).click()
  await expect(page.getByText('Request Sent!')).toBeVisible()
}

test('nezinu ko piedāvāt - zane izvēlas, edgars izvēli noraida', async ({ page }) => {
  await sendOpenRequest(page, 'Fausts', 'Zane Ozoliņa')
  await page.goto('/dashboard')
  const sent = page.getByTestId('outgoing-swap').filter({ hasText: 'Fausts' }).first()
  await expect(sent).toContainText('Waiting for Zane Ozoliņa to choose')

  // zane caur zvaniņu atver izvēli
  await logout(page)
  await loginAndWait(page, 'zane@e2e.test')
  await page.getByTestId('notif-bell').click()
  await page.getByTestId('notif-pick').click()
  const pick = page.getByTestId('pick-modal')
  await expect(pick).toContainText("Choose from Edgars Kalns's books")
  await pick.locator('.swap-book-option', { hasText: 'Kaija' }).click()
  await pick.getByTestId('pick-send').click()
  await expect(pick).toHaveCount(0)
  await expect(page.getByTestId('incoming-swap').filter({ hasText: 'Kaija' })).toContainText('Waiting for Edgars Kalns to confirm')

  // edgars redz izvēli un noraida
  await logout(page)
  await loginAndWait(page, 'edgars@e2e.test')
  const confirm = page.getByTestId('outgoing-swap').filter({ hasText: 'chose your' })
  await expect(confirm).toContainText('Zane Ozoliņa chose your Kaija for Fausts')
  await confirm.getByTestId('reject-swap').click()
  await expect(page.getByTestId('outgoing-swap').filter({ hasText: 'chose your' })).toHaveCount(0)
  await expect(page.locator('.book-card', { hasText: 'Kaija' })).toContainText('Available')

  // zanei paziņojums, grāmata atkal brīva
  await logout(page)
  await loginAndWait(page, 'zane@e2e.test')
  await expect(page.locator('.book-card', { hasText: 'Fausts' })).toContainText('Available')
  await page.getByTestId('notif-bell').click()
  await expect(page.getByTestId('notif-item').first()).toContainText('Edgars Kalns declined your choice')
})

test('pieņemta apmaiņa samaina grāmatas, un to var novērtēt', async ({ page }) => {
  await sendRequest(page)

  await logout(page)
  await loginAndWait(page, 'zane@e2e.test')
  await incoming(page).getByRole('button', { name: 'Accept' }).click()
  await expect(incoming(page)).toHaveCount(0)
  await expect(page.locator('.book-card', { hasText: 'Kaija' })).toBeVisible()
  await expect(page.locator('.book-card', { hasText: 'Fausts' })).toHaveCount(0)

  await logout(page)
  await loginAndWait(page, 'edgars@e2e.test')
  await expect(page.locator('.book-card', { hasText: 'Fausts' })).toBeVisible()

  await page.goto('/profile')
  const swap = page.locator('.card').filter({ hasText: 'Kaija' }).filter({ has: page.getByRole('button', { name: 'Rate' }) })
  await swap.getByRole('button', { name: 'Rate' }).click()

  const modal = page.locator('.modal-card', { hasText: 'Fausts' })
  await modal.locator('.star').nth(3).click()
  await modal.locator('#rating-review').fill('Laba grāmata, ātra apmaiņa.')
  await modal.getByRole('button', { name: 'Submit' }).click()
  await expect(modal).toHaveCount(0)

  // rate pogas vairs nav, rāda 4 zvaigznes
  await expect(page.getByRole('button', { name: 'Rate' })).toHaveCount(0)
  await expect(page.getByText('★★★★☆')).toBeVisible()
})

// pēc iepriekšējā testa fausts ir edgaram, kaija zanei - apmaina atpakaļ
test('nezinu ko piedāvāt - zane izvēlas, edgars apstiprina zvaniņā', async ({ page }) => {
  await sendOpenRequest(page, 'Kaija', 'Zane Ozoliņa')

  await logout(page)
  await loginAndWait(page, 'zane@e2e.test')
  await page.getByTestId('incoming-swap').filter({ hasText: 'Edgars Kalns' }).getByTestId('pick-open').click()
  const pick = page.getByTestId('pick-modal')
  await pick.locator('.swap-book-option', { hasText: 'Fausts' }).click()
  await pick.getByTestId('pick-send').click()
  await expect(pick).toHaveCount(0)

  await logout(page)
  await loginAndWait(page, 'edgars@e2e.test')
  await page.getByTestId('notif-bell').click()
  const req = page.locator('.notif-swap', { hasText: 'chose your' })
  await expect(req).toContainText('Zane Ozoliņa chose your Fausts for Kaija')
  await req.getByRole('button', { name: '✓ Confirm' }).click()
  await expect(req).toHaveCount(0)

  // grāmatas samainītas
  await page.keyboard.press('Escape')
  await page.goto('/dashboard')
  await expect(page.locator('.book-card', { hasText: 'Kaija' })).toBeVisible()
  await expect(page.locator('.book-card', { hasText: 'Fausts' })).toHaveCount(0)

  await logout(page)
  await loginAndWait(page, 'zane@e2e.test')
  await expect(page.locator('.book-card', { hasText: 'Fausts' })).toBeVisible()
  await page.getByTestId('notif-bell').click()
  await expect(page.getByTestId('notif-item').first()).toContainText('You get "Fausts"')
})

// līga piedāvā harry potter pret mazo princi, anna palūdz citu (bille), līga noraida - grāmatas paliek kā bija
// (dune un hobits citos testos jau ir apmaiņā)
test('īpašnieks palūdz citu grāmatu, pieprasītājs atbild', async ({ page }) => {
  await loginAndWait(page, 'liga@e2e.test')
  await page.goto('/browse?search=MazaisPrincis')
  await page.locator('.book-card:not(.skeleton-card)').first().click()
  await page.locator('.copy-row', { hasText: 'Anna Ozola' }).locator('.btn-swap').click()
  await page.locator('.swap-book-option', { hasText: 'HarryPotter' }).click()
  await page.getByRole('button', { name: 'Send Request' }).click()
  await expect(page.getByText('Request Sent!')).toBeVisible()

  // anna zvaniņā spiež "palūgt citu"
  await logout(page)
  await loginAndWait(page, 'anna@e2e.test')
  await page.getByTestId('notif-bell').click()
  await page.locator('.notif-swap', { hasText: 'Līga Kalniņa' }).getByTestId('notif-ask-other').click()
  const pick = page.getByTestId('pick-modal')
  await expect(pick).toContainText('Instead of HarryPotter')
  // harry potter jau aizņemts piedāvājumā, to izvēlē nerāda
  await expect(pick.locator('.swap-book-option', { hasText: 'HarryPotter' })).toHaveCount(0)
  await pick.locator('.swap-book-option', { hasText: 'Bille' }).click()
  await pick.getByTestId('pick-send').click()
  await expect(pick).toHaveCount(0)
  await expect(page.getByTestId('incoming-swap').filter({ hasText: 'MazaisPrincis' })).toContainText('Waiting for Līga Kalniņa to confirm')

  // līga redz pretpiedāvājumu un noraida
  await logout(page)
  await loginAndWait(page, 'liga@e2e.test')
  await page.getByTestId('notif-bell').click()
  await expect(page.getByTestId('notif-item').first()).toContainText('Anna Ozola asked for "Bille" instead of "HarryPotter"')
  const req = page.locator('.notif-swap', { hasText: 'chose your' })
  await expect(req).toContainText('Anna Ozola chose your Bille for MazaisPrincis')
  await req.getByRole('button', { name: 'Decline' }).click()
  await expect(req).toHaveCount(0)

  // visas grāmatas atkal pieejamas
  await page.keyboard.press('Escape')
  await page.goto('/dashboard')
  await expect(page.locator('.book-card', { hasText: 'Bille' })).toContainText('Available')
  await expect(page.locator('.book-card', { hasText: 'HarryPotter' })).toContainText('Available')
})
