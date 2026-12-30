// CraftFlow — service-dependent appointment purpose suggestions.
// Keyed by keywords found in the service name so suggestions reflect the
// actual service data returned by the API, without inventing services.
// Every category returns at least three suggestions; a generic default is
// used when no category matches.

export function purposeSuggestionsForService(serviceName) {
  const name = String(serviceName || '').toLowerCase();

  const categories = [
    {
      keys: ['wardrobe', 'closet', 'cupboard'],
      list: [
        'Walk-in wardrobe consultation',
        'Custom wardrobe measurement',
        'Wardrobe design discussion',
      ],
    },
    {
      keys: ['table', 'dining', 'desk'],
      list: [
        'Table measurement appointment',
        'Table design consultation',
        'Custom table build discussion',
      ],
    },
    {
      keys: ['chair', 'seat', 'stool'],
      list: [
        'Chair measurement',
        'Chair design consultation',
        'Custom seating discussion',
      ],
    },
    {
      keys: ['cabinet'],
      list: [
        'Cabinet consultation',
        'Cabinet measurement',
        'Cabinet design discussion',
      ],
    },
    {
      keys: ['bed'],
      list: [
        'Bed measurement',
        'Bed design consultation',
        'Custom bed build discussion',
      ],
    },
    {
      keys: ['sofa', 'couch'],
      list: [
        'Sofa consultation',
        'Sofa measurement',
        'Custom sofa design discussion',
      ],
    },
    {
      keys: ['shelf', 'bookcase', 'shelving'],
      list: [
        'Shelving consultation',
        'Shelf measurement',
        'Custom bookcase discussion',
      ],
    },
    {
      keys: ['consultation'],
      list: [
        'Initial design consultation',
        'Project requirements discussion',
        'Workshop walk-in consultation',
      ],
    },
    {
      keys: ['measurement', 'measure'],
      list: [
        'On-site measurement',
        'Space measurement appointment',
        'Detailed measurement consultation',
      ],
    },
    {
      keys: ['repair', 'restore'],
      list: [
        'Repair assessment',
        'Furniture repair consultation',
        'Restoration discussion',
      ],
    },
    {
      keys: ['refinish', 'finish', 'sand'],
      list: [
        'Refinishing consultation',
        'Finish selection discussion',
        'Surface restoration consultation',
      ],
    },
    {
      keys: ['installation', 'install'],
      list: [
        'Installation consultation',
        'Site measurement for installation',
        'Installation planning discussion',
      ],
    },
    {
      keys: ['custom', 'bespoke'],
      list: [
        'Custom design consultation',
        'Custom piece discussion',
        'Bespoke furniture consultation',
      ],
    },
  ];

  for (const category of categories) {
    if (category.keys.some((key) => name.includes(key))) {
      return category.list;
    }
  }

  return [
    'Service consultation',
    'Project requirements discussion',
    'Walk-in appointment',
  ];
}
