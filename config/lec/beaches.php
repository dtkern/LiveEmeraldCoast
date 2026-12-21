<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Beaches (seed data)
|--------------------------------------------------------------------------
|
| BeachSeeder creates the beaches missing here and never changes one that
| exists: the owner edits names, centers, radii and keywords in the
| dashboard. An access point joins the nearest beach whose radius (miles)
| contains it and, when the beach has keywords, whose name or area name
| contains one of them (case ignored). Rosemary and Alys Beach have no
| public access in the source data; they are listed because visitors look
| them up. "Perido" is how the DEP data spells one of the park's points.
| A center must be on land for NWS (Mexico Beach's waterline point is in
| marine zone GMZ751; 29.9445, -85.4135 is in FLZ112).
|
*/

return [

    'beaches' => [
        ['slug' => 'mexico-beach', 'name' => 'Mexico Beach', 'county' => 'bay', 'town' => 'mexico-beach', 'latitude' => 29.9445, 'longitude' => -85.4135, 'radius' => 2.0, 'keywords' => []],
        ['slug' => 'st-andrews-state-park', 'name' => 'St. Andrews State Park', 'county' => 'bay', 'town' => 'panama-city-beach', 'latitude' => 30.12869, 'longitude' => -85.73799, 'radius' => 1.0, 'keywords' => ['St. Andrews', 'St Andrews']],
        ['slug' => 'shell-island', 'name' => 'Shell Island', 'county' => 'bay', 'town' => 'panama-city-beach', 'latitude' => 30.08336, 'longitude' => -85.66178, 'radius' => 4.0, 'keywords' => ['Shell Island']],
        ['slug' => 'thomas-drive-beach', 'name' => 'Thomas Drive Beaches', 'county' => 'bay', 'town' => 'panama-city-beach', 'latitude' => 30.15176, 'longitude' => -85.76875, 'radius' => 2.2, 'keywords' => []],
        ['slug' => 'mb-miller-county-pier', 'name' => 'M.B. Miller County Pier', 'county' => 'bay', 'town' => 'panama-city-beach', 'latitude' => 30.19040, 'longitude' => -85.83101, 'radius' => 2.3, 'keywords' => []],
        ['slug' => 'pier-park', 'name' => 'Pier Park Beach', 'county' => 'bay', 'town' => 'panama-city-beach', 'latitude' => 30.21575, 'longitude' => -85.87710, 'radius' => 2.7, 'keywords' => []],
        ['slug' => 'laguna-beach', 'name' => 'Laguna Beach', 'county' => 'bay', 'town' => 'laguna-beach', 'latitude' => 30.25291, 'longitude' => -85.95513, 'radius' => 2.7, 'keywords' => []],
        ['slug' => 'camp-helen-state-park', 'name' => 'Camp Helen State Park', 'county' => 'bay', 'town' => 'inlet-beach', 'latitude' => 30.27528, 'longitude' => -85.99049, 'radius' => 1.0, 'keywords' => ['Camp Helen']],
        ['slug' => 'inlet-beach', 'name' => 'Inlet Beach', 'county' => 'walton', 'town' => 'inlet-beach', 'latitude' => 30.27402, 'longitude' => -86.00393, 'radius' => 0.8, 'keywords' => []],
        ['slug' => 'rosemary-beach', 'name' => 'Rosemary Beach', 'county' => 'walton', 'town' => 'rosemary-beach', 'latitude' => 30.2803, 'longitude' => -86.0156, 'radius' => 0.5, 'keywords' => []],
        ['slug' => 'alys-beach', 'name' => 'Alys Beach', 'county' => 'walton', 'town' => 'alys-beach', 'latitude' => 30.2841, 'longitude' => -86.0300, 'radius' => 0.6, 'keywords' => []],
        ['slug' => 'seacrest-beach', 'name' => 'Seacrest Beach', 'county' => 'walton', 'town' => 'alys-beach', 'latitude' => 30.28928, 'longitude' => -86.04676, 'radius' => 1.0, 'keywords' => []],
        ['slug' => 'deer-lake-state-park', 'name' => 'Deer Lake State Park', 'county' => 'walton', 'town' => 'seagrove-beach', 'latitude' => 30.30573, 'longitude' => -86.07477, 'radius' => 1.0, 'keywords' => ['Deer Lake']],
        ['slug' => 'seagrove-beach', 'name' => 'Seagrove Beach', 'county' => 'walton', 'town' => 'seagrove-beach', 'latitude' => 30.31456, 'longitude' => -86.12080, 'radius' => 2.2, 'keywords' => []],
        ['slug' => 'seaside', 'name' => 'Seaside', 'county' => 'walton', 'town' => 'seaside', 'latitude' => 30.31769, 'longitude' => -86.13156, 'radius' => 0.5, 'keywords' => []],
        ['slug' => 'watercolor', 'name' => 'WaterColor', 'county' => 'walton', 'town' => 'watercolor', 'latitude' => 30.32149, 'longitude' => -86.14232, 'radius' => 0.5, 'keywords' => []],
        ['slug' => 'grayton-beach-state-park', 'name' => 'Grayton Beach State Park', 'county' => 'walton', 'town' => 'grayton-beach', 'latitude' => 30.32431, 'longitude' => -86.15449, 'radius' => 1.8, 'keywords' => ['State Park', 'Grayton Beach Park']],
        ['slug' => 'grayton-beach', 'name' => 'Grayton Beach', 'county' => 'walton', 'town' => 'grayton-beach', 'latitude' => 30.32915, 'longitude' => -86.16609, 'radius' => 1.0, 'keywords' => []],
        ['slug' => 'blue-mountain-beach', 'name' => 'Blue Mountain Beach', 'county' => 'walton', 'town' => 'blue-mountain-beach', 'latitude' => 30.33802, 'longitude' => -86.20090, 'radius' => 1.0, 'keywords' => []],
        ['slug' => 'ed-walline-beach', 'name' => 'Santa Rosa Beach (Ed Walline Park)', 'county' => 'walton', 'town' => 'santa-rosa-beach', 'latitude' => 30.34667, 'longitude' => -86.22993, 'radius' => 0.8, 'keywords' => []],
        ['slug' => 'dune-allen-beach', 'name' => 'Dune Allen Beach', 'county' => 'walton', 'town' => 'dune-allen-beach', 'latitude' => 30.35335, 'longitude' => -86.25501, 'radius' => 0.8, 'keywords' => []],
        ['slug' => 'topsail-hill-preserve-state-park', 'name' => 'Topsail Hill Preserve State Park', 'county' => 'walton', 'town' => 'santa-rosa-beach', 'latitude' => 30.36103, 'longitude' => -86.27884, 'radius' => 2.0, 'keywords' => ['Topsail']],
        ['slug' => 'miramar-beach', 'name' => 'Miramar Beach', 'county' => 'walton', 'town' => 'miramar-beach', 'latitude' => 30.37810, 'longitude' => -86.38747, 'radius' => 2.5, 'keywords' => []],
        ['slug' => 'james-lee-park', 'name' => 'James Lee Park', 'county' => 'okaloosa', 'town' => 'destin', 'latitude' => 30.38056, 'longitude' => -86.40890, 'radius' => 0.6, 'keywords' => []],
        ['slug' => 'crystal-beach', 'name' => 'Crystal Beach', 'county' => 'okaloosa', 'town' => 'destin', 'latitude' => 30.38246, 'longitude' => -86.42339, 'radius' => 0.6, 'keywords' => []],
        ['slug' => 'henderson-beach-state-park', 'name' => 'Henderson Beach State Park', 'county' => 'okaloosa', 'town' => 'destin', 'latitude' => 30.38446, 'longitude' => -86.44562, 'radius' => 1.0, 'keywords' => []],
        ['slug' => 'norriego-point', 'name' => 'Norriego Point', 'county' => 'okaloosa', 'town' => 'destin', 'latitude' => 30.39035, 'longitude' => -86.50838, 'radius' => 2.0, 'keywords' => []],
        ['slug' => 'john-beasley-park', 'name' => 'John Beasley Park', 'county' => 'okaloosa', 'town' => 'okaloosa-island', 'latitude' => 30.39455, 'longitude' => -86.58387, 'radius' => 1.0, 'keywords' => []],
        ['slug' => 'okaloosa-island-beach', 'name' => 'Okaloosa Island Beach', 'county' => 'okaloosa', 'town' => 'okaloosa-island', 'latitude' => 30.39717, 'longitude' => -86.61663, 'radius' => 1.5, 'keywords' => []],
        ['slug' => 'navarre-beach', 'name' => 'Navarre Beach', 'county' => 'santa_rosa', 'town' => 'navarre-beach', 'latitude' => 30.37762, 'longitude' => -86.88483, 'radius' => 2.5, 'keywords' => []],
        ['slug' => 'opal-beach', 'name' => 'Opal Beach', 'county' => 'escambia', 'town' => 'navarre-beach', 'latitude' => 30.36462, 'longitude' => -86.96692, 'radius' => 3.0, 'keywords' => ['Seashore']],
        ['slug' => 'pensacola-beach-park-east', 'name' => 'Pensacola Beach Park East', 'county' => 'escambia', 'town' => 'pensacola-beach', 'latitude' => 30.34644, 'longitude' => -87.06155, 'radius' => 2.5, 'keywords' => []],
        ['slug' => 'casino-beach', 'name' => 'Pensacola Beach (Casino Beach)', 'county' => 'escambia', 'town' => 'pensacola-beach', 'latitude' => 30.33183, 'longitude' => -87.14071, 'radius' => 2.5, 'keywords' => []],
        ['slug' => 'fort-pickens', 'name' => 'Fort Pickens', 'county' => 'escambia', 'town' => 'pensacola-beach', 'latitude' => 30.31741, 'longitude' => -87.26164, 'radius' => 5.0, 'keywords' => ['Pickens', 'West Santa Rosa Island']],
        ['slug' => 'johnson-beach', 'name' => 'Johnson Beach', 'county' => 'escambia', 'town' => 'perdido-key', 'latitude' => 30.30338, 'longitude' => -87.39762, 'radius' => 2.5, 'keywords' => ['Johnson', 'Seashore']],
        ['slug' => 'perdido-key-beach', 'name' => 'Perdido Key Beach', 'county' => 'escambia', 'town' => 'perdido-key', 'latitude' => 30.29303, 'longitude' => -87.45434, 'radius' => 2.7, 'keywords' => []],
        ['slug' => 'perdido-key-state-park', 'name' => 'Perdido Key State Park', 'county' => 'escambia', 'town' => 'perdido-key', 'latitude' => 30.29053, 'longitude' => -87.47162, 'radius' => 1.0, 'keywords' => ['Perdido Key State Park', 'Perido Key State Park']],
    ],

];
