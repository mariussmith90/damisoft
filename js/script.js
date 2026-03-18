// Document ready function
document.addEventListener("DOMContentLoaded", () => {
  // Auto-hide alerts after 5 seconds
  const alerts = document.querySelectorAll(".alert")
  if (alerts.length > 0) {
    setTimeout(() => {
      alerts.forEach((alert) => {
        alert.style.opacity = "0"
        setTimeout(() => {
          alert.style.display = "none"
        }, 300)
      })
    }, 5000)
  }

  // Ensure sidebar is always visible on desktop
  const sidebar = document.querySelector(".sidebar")
  const mainContent = document.querySelector(".main-content")

  if (sidebar && mainContent) {
    sidebar.style.width = "var(--sidebar-width)"
    mainContent.style.marginLeft = "var(--sidebar-width)"
  }

  // Mobile menu toggle functionality
  const menuToggle = document.querySelector(".menu-toggle")
  if (menuToggle && sidebar) {
    menuToggle.addEventListener("click", () => {
      sidebar.classList.toggle("active")
    })

    // Close sidebar when clicking outside on mobile
    document.addEventListener("click", (event) => {
      const isClickInsideSidebar = sidebar.contains(event.target)
      const isClickOnMenuToggle = menuToggle.contains(event.target)

      if (
        !isClickInsideSidebar &&
        !isClickOnMenuToggle &&
        window.innerWidth <= 768 &&
        sidebar.classList.contains("active")
      ) {
        sidebar.classList.remove("active")
      }
    })
  }

  // Handle window resize
  window.addEventListener("resize", () => {
    if (window.innerWidth > 768 && sidebar) {
      sidebar.classList.remove("active")
    }
  })

  // Add mobile menu toggle button to header if it doesn't exist
  const header = document.querySelector(".header")
  if (header && !header.querySelector(".menu-toggle")) {
    const toggleBtn = document.createElement("button")
    toggleBtn.className = "menu-toggle"
    toggleBtn.innerHTML = '<i class="fas fa-bars"></i>'

    // Insert at the beginning of header
    header.insertBefore(toggleBtn, header.firstChild)

    // Add click event
    toggleBtn.addEventListener("click", () => {
      sidebar.classList.toggle("active")
    })
  }

  // Initialize enhanced image modal functionality
  initEnhancedImageModal()
})

// Enhanced Image Modal for Mobile
function initEnhancedImageModal() {
  // Find all images that should open in modal
  const modalImages = document.querySelectorAll('img[data-modal="true"], .modal-trigger img')

  // Add click event to each image
  modalImages.forEach((img) => {
    img.style.cursor = "pointer"
    img.addEventListener("click", function () {
      openEnhancedImageModal(this.src, this.alt)
    })
  })

  // Also add click event to any elements with class 'image-preview'
  const imagePreviewElements = document.querySelectorAll(".image-preview")
  imagePreviewElements.forEach((element) => {
    element.style.cursor = "pointer"
    element.addEventListener("click", function () {
      const imgSrc = this.getAttribute("data-src") || this.src || this.querySelector("img")?.src
      const imgAlt = this.getAttribute("data-alt") || this.alt || this.querySelector("img")?.alt || ""
      if (imgSrc) {
        openEnhancedImageModal(imgSrc, imgAlt)
      }
    })
  })
}

// Function to open enhanced image modal
function openEnhancedImageModal(imgSrc, imgAlt = "") {
  // Check if modal already exists
  let modal = document.getElementById("enhancedImageModal")

  // If modal doesn't exist, create it
  if (!modal) {
    modal = document.createElement("div")
    modal.id = "enhancedImageModal"
    modal.className = "modal"

    // Create modal content
    const modalContent = `
      <div class="image-modal-content">
        <div class="modal-close">&times;</div>
        <div class="modal-image-container">
          <div class="modal-loading"></div>
          <img id="enhancedModalImage" class="modal-image" src="/placeholder.svg" alt="">
        </div>
        <div class="modal-caption"></div>
        <div class="modal-controls">
          <button class="modal-control-btn zoom-in"><i class="fas fa-search-plus"></i></button>
          <button class="modal-control-btn zoom-out"><i class="fas fa-search-minus"></i></button>
          <button class="modal-control-btn reset-zoom"><i class="fas fa-undo"></i></button>
        </div>
      </div>
    `

    modal.innerHTML = modalContent
    document.body.appendChild(modal)

    // Add event listeners for modal controls
    setupModalControls(modal)
  }

  // Get modal elements
  const modalImage = modal.querySelector("#enhancedModalImage")
  const modalCaption = modal.querySelector(".modal-caption")
  const modalLoading = modal.querySelector(".modal-loading")

  // Show loading indicator
  modalLoading.style.display = "block"

  // Set image source and show modal
  modalImage.onload = () => {
    modalLoading.style.display = "none"
  }

  modalImage.src = imgSrc

  // Set caption if alt text exists
  if (imgAlt && imgAlt.trim() !== "") {
    modalCaption.textContent = imgAlt
    modalCaption.classList.add("visible")
  } else {
    modalCaption.classList.remove("visible")
  }

  // Show modal
  modal.style.display = "block"

  // Prevent scrolling on body
  document.body.style.overflow = "hidden"

  // Reset zoom level
  modalImage.style.transform = "scale(1)"
}

// Setup modal controls and interactions
function setupModalControls(modal) {
  const modalImage = modal.querySelector("#enhancedModalImage")
  const closeBtn = modal.querySelector(".modal-close")
  const zoomInBtn = modal.querySelector(".zoom-in")
  const zoomOutBtn = modal.querySelector(".zoom-out")
  const resetZoomBtn = modal.querySelector(".reset-zoom")

  // Current zoom level
  let currentZoom = 1
  let startX,
    startY,
    isDragging = false
  let translateX = 0,
    translateY = 0

  // Close modal
  closeBtn.addEventListener("click", () => {
    modal.style.display = "none"
    document.body.style.overflow = ""
  })

  // Close modal when clicking outside the image
  modal.addEventListener("click", (e) => {
    if (e.target === modal) {
      modal.style.display = "none"
      document.body.style.overflow = ""
    }
  })

  // Zoom in
  zoomInBtn.addEventListener("click", () => {
    if (currentZoom < 3) {
      currentZoom += 0.5
      updateImageTransform()
    }
  })

  // Zoom out
  zoomOutBtn.addEventListener("click", () => {
    if (currentZoom > 0.5) {
      currentZoom -= 0.5
      updateImageTransform()
    }
  })

  // Reset zoom
  resetZoomBtn.addEventListener("click", () => {
    currentZoom = 1
    translateX = 0
    translateY = 0
    updateImageTransform()
  })

  // Double tap to zoom
  let lastTap = 0
  modalImage.addEventListener("click", (e) => {
    const currentTime = new Date().getTime()
    const tapLength = currentTime - lastTap
    if (tapLength < 300 && tapLength > 0) {
      // Double tap detected
      if (currentZoom === 1) {
        currentZoom = 2
      } else {
        currentZoom = 1
        translateX = 0
        translateY = 0
      }
      updateImageTransform()
      e.preventDefault()
    }
    lastTap = currentTime
  })

  // Pinch to zoom (touch devices)
  let initialDistance = 0
  let initialZoom = 1

  modalImage.addEventListener("touchstart", (e) => {
    if (e.touches.length === 2) {
      initialDistance = getTouchDistance(e.touches)
      initialZoom = currentZoom
      e.preventDefault()
    } else if (e.touches.length === 1) {
      startDrag(e.touches[0].clientX, e.touches[0].clientY)
      e.preventDefault()
    }
  })

  modalImage.addEventListener("touchmove", (e) => {
    if (e.touches.length === 2) {
      const distance = getTouchDistance(e.touches)
      const scale = distance / initialDistance
      currentZoom = Math.min(Math.max(initialZoom * scale, 0.5), 3)
      updateImageTransform()
      e.preventDefault()
    } else if (e.touches.length === 1 && isDragging && currentZoom > 1) {
      moveImage(e.touches[0].clientX, e.touches[0].clientY)
      e.preventDefault()
    }
  })

  modalImage.addEventListener("touchend", () => {
    isDragging = false
  })

  // Mouse drag to pan (when zoomed)
  modalImage.addEventListener("mousedown", (e) => {
    if (currentZoom > 1) {
      startDrag(e.clientX, e.clientY)
      e.preventDefault()
    }
  })

  modalImage.addEventListener("mousemove", (e) => {
    if (isDragging && currentZoom > 1) {
      moveImage(e.clientX, e.clientY)
      e.preventDefault()
    }
  })

  modalImage.addEventListener("mouseup", () => {
    isDragging = false
  })

  modalImage.addEventListener("mouseleave", () => {
    isDragging = false
  })

  // Helper functions
  function getTouchDistance(touches) {
    return Math.hypot(touches[0].clientX - touches[1].clientX, touches[0].clientY - touches[1].clientY)
  }

  function startDrag(x, y) {
    startX = x
    startY = y
    isDragging = true
  }

  function moveImage(x, y) {
    const deltaX = x - startX
    const deltaY = y - startY

    translateX += deltaX
    translateY += deltaY

    // Limit panning to reasonable bounds
    const maxTranslate = 100 * currentZoom
    translateX = Math.min(Math.max(translateX, -maxTranslate), maxTranslate)
    translateY = Math.min(Math.max(translateY, -maxTranslate), maxTranslate)

    updateImageTransform()

    startX = x
    startY = y
  }

  function updateImageTransform() {
    modalImage.style.transform = `scale(${currentZoom}) translate(${translateX / currentZoom}px, ${translateY / currentZoom}px)`
  }

  // Keyboard controls
  document.addEventListener("keydown", (e) => {
    if (modal.style.display === "block") {
      if (e.key === "Escape") {
        modal.style.display = "none"
        document.body.style.overflow = ""
      } else if (e.key === "+" || e.key === "=") {
        if (currentZoom < 3) {
          currentZoom += 0.5
          updateImageTransform()
        }
      } else if (e.key === "-") {
        if (currentZoom > 0.5) {
          currentZoom -= 0.5
          updateImageTransform()
        }
      } else if (e.key === "0") {
        currentZoom = 1
        translateX = 0
        translateY = 0
        updateImageTransform()
      }
    }
  })
}

// Image preview functionality
function previewImage(input, previewId) {
  if (input.files && input.files[0]) {
    const reader = new FileReader()

    reader.onload = (e) => {
      const preview = document.getElementById(previewId)
      preview.src = e.target.result
      preview.style.display = "block"
    }

    reader.readAsDataURL(input.files[0])
  }
}

// Legacy image modal function (for backward compatibility)
function openImageModal(imgSrc) {
  // Use the enhanced modal instead
  openEnhancedImageModal(imgSrc)
}

// Dynamic form fields
function addFormField(containerId, fieldHtml) {
  const container = document.getElementById(containerId)
  const fieldDiv = document.createElement("div")
  fieldDiv.className = "dynamic-field"
  fieldDiv.innerHTML = fieldHtml
  container.appendChild(fieldDiv)

  // Add remove button event listener
  const removeBtn = fieldDiv.querySelector(".remove-field")
  if (removeBtn) {
    removeBtn.addEventListener("click", () => {
      container.removeChild(fieldDiv)
    })
  }
}

// Display real filename without fakepath
document.addEventListener("DOMContentLoaded", () => {
  // Handle file inputs to show only filename
  const fileInputs = document.querySelectorAll('input[type="file"]')

  fileInputs.forEach((input) => {
    input.addEventListener("change", (e) => {
      // Get the file name without path
      const fileName = e.target.value.split("\\").pop()

      // Find the closest label or create one
      let fileLabel = input.nextElementSibling
      if (!fileLabel || !fileLabel.classList.contains("file-name-display")) {
        fileLabel = document.createElement("span")
        fileLabel.classList.add("file-name-display")
        input.parentNode.insertBefore(fileLabel, input.nextSibling)
      }

      // Update the label with the file name
      if (fileName) {
        fileLabel.textContent = "Fișier selectat: " + fileName
        fileLabel.style.display = "inline-block"
      } else {
        fileLabel.style.display = "none"
      }
    })
  })
})
