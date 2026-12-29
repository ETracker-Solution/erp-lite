(function () {
    function checkoutId() {
        // getRandomValues also works on local HTTP installations.
        const bytes = crypto.getRandomValues(new Uint8Array(16))
        bytes[6] = (bytes[6] & 15) | 64
        bytes[8] = (bytes[8] & 63) | 128
        return Array.from(bytes, (b, i) =>
            ([4, 6, 8, 10].includes(i) ? '-' : '') + b.toString(16).padStart(2, '0')
        ).join('')
    }

    window.posCheckout = {
        data() {
            return { pendingCheckout: null, isDisabled: false, storageError: false }
        },
        mounted() {
            try {
                const saved = sessionStorage.getItem(this.checkoutKey)
                if (!saved) return
                const pending = JSON.parse(saved)
                if (!pending.payload.pos_request_id || !Array.isArray(pending.payload.products) ||
                    !pending.payload.products.length) throw new Error()
                this.pendingCheckout = pending
            } catch {
                this.storageError = true
            }
        },
        methods: {
            checkoutIsCurrent() {
                // A page restored with Back must not submit or clear a superseded checkout.
                try {
                    const saved = sessionStorage.getItem(this.checkoutKey)
                    const current = this.pendingCheckout ? JSON.stringify(this.pendingCheckout) : null
                    if (saved === current) return true
                } catch {
                    // Fail closed if storage was disabled after mounting.
                }
                this.storageError = true
                return false
            },
            submitOrder() {
                if (this.isDisabled || this.pendingCheckout || this.storageError) return
                if (!this.selectedProducts.length) return toastr.error('No Product Added to Sell')
                if (!this.checkoutIsCurrent()) {
                    this.closePaymentModal()
                    return
                }

                // Freeze the submitted values before any network activity. Never store OTP or customer profiles.
                try {
                    const saved = JSON.stringify({
                        heldBill: this.selectedOnHoldOrderToPos?.identifier,
                        conflict: false,
                        payload: { ...this.checkoutPayload(), pos_request_id: checkoutId() }
                    })
                    sessionStorage.setItem(this.checkoutKey, saved)
                    this.pendingCheckout = JSON.parse(saved)
                } catch {
                    this.storageError = true
                    this.closePaymentModal()
                    return toastr.error('Cannot save checkout for retry. Sale was not sent.')
                }
                this.closePaymentModal()
                return this.sendPendingCheckout()
            },
            async sendPendingCheckout() {
                if (this.isDisabled || !this.pendingCheckout || this.pendingCheckout.conflict ||
                    this.pendingCheckout.rejected || this.storageError) return
                if (!this.checkoutIsCurrent()) return
                this.isDisabled = true
                const { payload } = this.pendingCheckout
                let result
                try {
                    const response = await axios.post(this.config.store_sell_url, payload, {
                        headers: { Accept: 'application/json' },
                        timeout: 60000
                    })
                    if (!this.checkoutIsCurrent()) return
                    result = response.data
                    if (result?.success !== true || typeof result.replayed !== 'boolean' ||
                        !Number.isSafeInteger(result.sale?.id) || result.sale.id <= 0) {
                        throw new Error('Missing sale confirmation')
                    }
                } catch (error) {
                    if (!this.checkoutIsCurrent()) return
                    const { status, data } = error.response || {}
                    if (status === 422 && (data?.success === false || data?.errors)) {
                        if (this.selectedProducts.length) this.clearPendingCheckout()
                        else this.markCheckout('rejected')
                        this.getAllProducts(true)
                        toastr.error(data.message || 'Sale rejected. Check the bill before submitting again.')
                    } else {
                        if (status === 409) this.markCheckout('conflict')
                        toastr.warning('Check Orders before collecting any further payment.')
                    }
                    return
                } finally {
                    this.isDisabled = false
                }

                // A UI or printer failure after confirmation must never turn into a sale retry.
                this.completeCheckout(result.replayed)
                toastr.success('Sale saved')
                this.printInvoice(result.sale.id)
            },
            markCheckout(state) {
                this.pendingCheckout = { ...this.pendingCheckout, [state]: true }
                try {
                    sessionStorage.setItem(this.checkoutKey, JSON.stringify(this.pendingCheckout))
                } catch {
                    this.storageError = true
                }
            },
            dismissRejectedCheckout() {
                if (this.pendingCheckout?.rejected && this.checkoutIsCurrent()) this.clearPendingCheckout()
            },
            clearPendingCheckout() {
                this.pendingCheckout = null
                try {
                    sessionStorage.removeItem(this.checkoutKey)
                } catch {
                    this.storageError = true
                }
            },
            confirmRecordedSale() {
                if (this.isDisabled || !this.pendingCheckout || !this.checkoutIsCurrent()) return
                if (window.confirm('Have you verified the saved invoice in Orders? This clears the bill without submitting it.')) {
                    this.completeCheckout(true)
                }
            },
            completeCheckout(replayed) {
                const { payload, heldBill } = this.pendingCheckout
                this.clearPendingCheckout()
                this.resetSaleForm()
                if (heldBill != null) {
                    try {
                        const bills = JSON.parse(sessionStorage.getItem('holdOrder') || '[]')
                        this.holdOrders = bills.filter(bill => bill.identifier !== heldBill)
                        sessionStorage.setItem('holdOrder', JSON.stringify(this.holdOrders))
                    } catch {
                        toastr.warning('Sale saved. Check held bills before reusing them.')
                    }
                }
                if (replayed || this.productsLoading) this.getAllProducts(true)
                else this.adjustLocalProductStock(payload.products)
                if (this.ordersLoaded || this.currentActiveMenu === 'orders') this.getAllOrders(true)
            }
        }
    }
})()
