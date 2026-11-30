import { mdiMusic, mdiYoutube } from '@mdi/js'
import FileTypeIcon from '../../../js/components/FileTypeIcon.vue'

describe('FileTypeIcon', () => {
  it('shows the audio and video icons', () => {
    cy.mount(FileTypeIcon, { props: { mime: 'audio/mpeg' } })
    cy.get('svg path').should('have.length', 1).and('have.attr', 'd', mdiMusic)

    cy.mount(FileTypeIcon, { props: { mime: 'video/mp4' } })
    cy.get('svg path').should('have.attr', 'd', mdiYoutube)
  })

  it('shows the generic file icon for other files', () => {
    cy.mount(FileTypeIcon, { props: { mime: 'application/pdf' } })
    cy.get('svg').should('have.attr', 'viewBox', '0 0 16 16').find('path').should('have.length', 2)

    cy.mount(FileTypeIcon)
    cy.get('svg').should('have.attr', 'width', '24')
  })
})
