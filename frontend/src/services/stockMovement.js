import api from './api'

export const stockMovementService = {
  /**
   * Menampilkan riwayat mutasi stok satu material (GET /api/materials/:id/stock-movements).
   */
  async getByMaterial(materialId) {
    const response = await api.get(`/materials/${materialId}/stock-movements`)
    return response.data.data || []
  },

  /**
   * Mencatat mutasi stok baru (POST /api/materials/:id/stock-movements).
   * Mengembalikan payload lengkap { status, message, data, low_stock }.
   */
  async create(materialId, payload) {
    const response = await api.post(`/materials/${materialId}/stock-movements`, payload)
    return response.data
  }
}

export default stockMovementService
