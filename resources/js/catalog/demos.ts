import type { ComponentType } from 'react';

import { RichHtmlDemo, RichTextDemo, TextLinkDemo } from '@/catalog/demos-atoms';
import { SkipToContentDemo } from '@/catalog/demos-infrastructure';
import {
    CallRegisterButtonDemo,
    CallStateBadgeDemo,
    LandingButtonBlockDemo,
    LandingCallsBlockDemo,
    LandingColumnsBlockDemo,
    LandingEventInfoBlockDemo,
    LandingFaqBlockDemo,
    LandingGalleryBlockDemo,
    LandingHeroBlockDemo,
    LandingHtmlTextBlockDemo,
    LandingRendererDemo,
    LandingRichTextBlockDemo,
    LandingSpacerBlockDemo,
    LandingTracksBlockDemo,
} from '@/catalog/demos-landing';
import { ActivityCardDemo, CategoryFilterDemo, EventFactDemo, EventSectionNavDemo, LocaleSwitcherDemo, PageNavDemo, ProgramDayNavDemo, SpeakerCardDemo } from '@/catalog/demos-molecules';
import { EventHeroDemo } from '@/catalog/demos-organisms';

/** Demo ejecutable de cada entrada del catálogo con `preview: 'demo'`, por el nombre de la entrada. */
export const demos: Record<string, ComponentType> = {
    RichText: RichTextDemo,
    RichHtml: RichHtmlDemo,
    TextLink: TextLinkDemo,
    EventFact: EventFactDemo,
    LocaleSwitcher: LocaleSwitcherDemo,
    EventSectionNav: EventSectionNavDemo,
    ProgramDayNav: ProgramDayNavDemo,
    ActivityCard: ActivityCardDemo,
    SpeakerCard: SpeakerCardDemo,
    PageNav: PageNavDemo,
    CategoryFilter: CategoryFilterDemo,
    EventHero: EventHeroDemo,
    SkipToContent: SkipToContentDemo,
    CallStateBadge: CallStateBadgeDemo,
    CallRegisterButton: CallRegisterButtonDemo,
    LandingRenderer: LandingRendererDemo,
    LandingHeroBlock: LandingHeroBlockDemo,
    LandingRichTextBlock: LandingRichTextBlockDemo,
    LandingHtmlTextBlock: LandingHtmlTextBlockDemo,
    LandingEventInfoBlock: LandingEventInfoBlockDemo,
    LandingCallsBlock: LandingCallsBlockDemo,
    LandingTracksBlock: LandingTracksBlockDemo,
    LandingFaqBlock: LandingFaqBlockDemo,
    LandingGalleryBlock: LandingGalleryBlockDemo,
    LandingButtonBlock: LandingButtonBlockDemo,
    LandingSpacerBlock: LandingSpacerBlockDemo,
    LandingColumnsBlock: LandingColumnsBlockDemo,
};
