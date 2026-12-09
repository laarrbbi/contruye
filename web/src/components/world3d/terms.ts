/**
 * What the works can name while they are shown: the stage a film belongs to,
 * what is being done at each moment of it, and what a part is when it is
 * touched. Only keys live here. The words are the course's own and come with
 * the module's script, behind its gate (config/course_world.php, `terms`;
 * CourseWorldTest checks every key has its words and that the module's text
 * says them): what the course does not name is drawn and left unnamed.
 */
export const TERMS = [
  // The stages of the works.
  'previos',
  'earthworks',
  'foundation',
  'structure',
  'facade',
  'roof',
  'installations',
  'finishes',
  'urbanisation',
  // Opening the works.
  'fence',
  'huts',
  'supplies',
  'setout',
  'protection',
  // Earthworks.
  'clearing',
  'earth',
  'pit_bottom',
  'groundwater',
  // Foundations and structure.
  'rebar',
  'footings',
  'tie_beams',
  'pour',
  'slabs',
  'probes',
  // The envelope.
  'brick',
  'insulation',
  'lining',
  'joinery',
  'glazing',
  // The roof.
  'waterproofing',
  'flood_test',
  'roof_protection',
  'terraces',
  // Installations.
  'water',
  'aerothermal',
  'electricity',
  'meters',
  'main_line',
  'branches',
  'ict',
  'riti',
  'rits',
  'fire',
  'extinguishers',
  'lift',
  'photovoltaic',
  // Finishes.
  'partitions',
  'flooring',
  'tiling',
  'paint',
  'doors',
  'wardrobes',
  'kitchen',
  'common',
  'garage',
  'portal',
  'stairs',
  // The street.
  'connections',
  'enclosure',
  'lighting',
  // What a tower has and the course's example does not (bank.ts): below ground.
  'diaphragm',
  'basement_dig',
  'pumping',
  'piles',
  'raft',
  'basement_waterproofing',
  'earthing',
  // Its structure and its envelope.
  'cast_in_place',
  'steel',
  'flat_slabs',
  'sate',
  'ventilated',
  // Its installations.
  'climate',
  'garage_extraction',
  'co_detection',
  'bie',
  'lifts',
  // Its finishes and its forecourt.
  'drywall',
  'garage_floor',
  'signage',
  'auto_door',
  'paving',
  'gardens',
  'furniture',
] as const

export type Term = (typeof TERMS)[number]
