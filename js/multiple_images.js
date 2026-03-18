/**
 * Multiple Images Handler for Worksheets
 * Manages the addition and removal of multiple image upload fields
 */

// Initialize the multiple images functionality
document.addEventListener("DOMContentLoaded", () => {
  initMultipleImagesHandlers()
})

function initMultipleImagesHandlers() {
  // Add handlers for existing add image buttons
  document.querySelectorAll(".add-reference-image-btn").forEach((button) => {
    button.addEventListener("click", function () {
      const productIndex = this.getAttribute("data-index")
      addImageField(productIndex, "reference")
    })
  })

  document.querySelectorAll(".add-product-image-btn").forEach((button) => {
    button.addEventListener("click", function () {
      const productIndex = this.getAttribute("data-index")
      addImageField(productIndex, "product")
    })
  })

  // Initialize image previews for existing fields
  document.querySelectorAll('.image-upload-field input[type="file"]').forEach((input) => {
    input.addEventListener("change", function () {
      previewUploadedImage(this)
    })
  })

  // Add handlers for existing remove buttons
  document.querySelectorAll(".remove-image-btn").forEach((button) => {
    button.addEventListener("click", function () {
      removeImageField(this)
    })
  })
}

// Add a new image upload field
function addImageField(productIndex, type) {
  const container = document.getElementById(`${type}-images-container-${productIndex}`)
  const fieldCount = container.querySelectorAll(".image-upload-field").length
  const newIndex = fieldCount

  const fieldId = `${type}_image_${productIndex}_${newIndex}`
  const previewId = `${type}_preview_${productIndex}_${newIndex}`

  const fieldHtml = `
        <div class="image-upload-field">
            <div class="form-group">
                <label for="${fieldId}">Imagine ${type === "reference" ? "Referință" : "Produs"} ${newIndex + 1}:</label>
                <input type="file" id="${fieldId}" name="${type}_images[${productIndex}][]" accept="image/*" onchange="previewUploadedImage(this)">
                <button type="button" class="btn btn-sm btn-danger remove-image-btn">
                    <i class="fas fa-trash"></i> Șterge
                </button>
            </div>
            <div class="image-preview-container">
                <img id="${previewId}" src="#" alt="Preview" class="image-preview" style="display: none;">
            </div>
        </div>
    `

  // Append the new field
  const tempDiv = document.createElement("div")
  tempDiv.innerHTML = fieldHtml
  const newField = tempDiv.firstElementChild
  container.appendChild(newField)

  // Add event listener to the remove button
  newField.querySelector(".remove-image-btn").addEventListener("click", function () {
    removeImageField(this)
  })
}

// Remove an image upload field
function removeImageField(button) {
  const field = button.closest(".image-upload-field")
  field.parentNode.removeChild(field)
}

// Preview an uploaded image
function previewUploadedImage(input) {
  const previewImg = input.parentElement.nextElementSibling.querySelector("img")

  if (input.files && input.files[0]) {
    const reader = new FileReader()

    reader.onload = (e) => {
      previewImg.src = e.target.result
      previewImg.style.display = "block"
    }

    reader.readAsDataURL(input.files[0])
  } else {
    previewImg.src = "#"
    previewImg.style.display = "none"
  }
}

// Display images in a modal gallery
function openImageGallery(productId, type) {
  const galleryModal = document.getElementById("imageGalleryModal")
  const galleryContainer = document.getElementById("galleryImagesContainer")
  const galleryTitle = document.getElementById("galleryTitle")

  // Clear previous images
  galleryContainer.innerHTML = ""

  // Set the title
  galleryTitle.textContent = type === "reference" ? "Imagini de Referință" : "Imagini Produs"

  // Get all images for this product and type
  const images = document.querySelectorAll(`.${type}-image-thumb[data-product-id="${productId}"]`)

  if (images.length === 0) {
    galleryContainer.innerHTML = '<p class="text-center">Nu există imagini disponibile.</p>'
  } else {
    // Create image carousel
    let carouselHtml = `
            <div class="gallery-carousel">
                <div class="gallery-main-image">
                    <img src="${images[0].getAttribute("data-full-src")}" alt="Imagine" id="galleryMainImage">
                </div>
                <div class="gallery-thumbnails">
        `

    images.forEach((img, index) => {
      const fullSrc = img.getAttribute("data-full-src")
      carouselHtml += `
                <div class="gallery-thumb${index === 0 ? " active" : ""}" onclick="changeGalleryImage('${fullSrc}', this)">
                    <img src="${img.src}" alt="Thumbnail">
                </div>
            `
    })

    carouselHtml += `
                </div>
            </div>
        `

    galleryContainer.innerHTML = carouselHtml
  }

  // Show the modal
  galleryModal.style.display = "block"
}

// Change the main image in the gallery
function changeGalleryImage(src, thumbElement) {
  document.getElementById("galleryMainImage").src = src

  // Update active thumbnail
  document.querySelectorAll(".gallery-thumb").forEach((thumb) => {
    thumb.classList.remove("active")
  })
  thumbElement.classList.add("active")
}

// Close the gallery modal
function closeGallery() {
  document.getElementById("imageGalleryModal").style.display = "none"
}
