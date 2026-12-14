import { useEffect, useId, useState } from 'react';
import Icon from './Icons';
import { cityLabel, cityService, countryName } from '../services/cityService';
import './CityPicker.css';

export default function CityPicker({ selectedCity, onSelect, error, required = false, defaultValue = '' }) {
  const listId = useId();
  const selectedCityLabel = selectedCity ? cityLabel(selectedCity) : '';
  const [query, setQuery] = useState(() => selectedCity ? cityLabel(selectedCity) : defaultValue);
  const [results, setResults] = useState([]);
  const [activeIndex, setActiveIndex] = useState(-1);
  const [open, setOpen] = useState(false);
  const [loadError, setLoadError] = useState('');
  const [searching, setSearching] = useState(false);

  useEffect(() => {
    if (selectedCityLabel) setQuery(selectedCityLabel);
  }, [selectedCityLabel]);

  useEffect(() => {
    const value = query.trim();
    if (value.length < 2 || (selectedCityLabel && value === selectedCityLabel)) {
      setResults([]);
      setLoadError('');
      setSearching(false);
      return undefined;
    }

    let active = true;
    setResults([]);
    setLoadError('');
    setSearching(true);
    const timer = window.setTimeout(() => {
      cityService.search(value)
        .then((cities) => {
          if (active) {
            setResults(cities);
            setOpen(true);
            setActiveIndex(-1);
            setLoadError('');
          }
        })
        .catch((err) => {
          if (active) {
            setResults([]);
            setLoadError(err.message);
          }
        })
        .finally(() => {
          if (active) setSearching(false);
        });
    }, 250);
    return () => {
      active = false;
      window.clearTimeout(timer);
    };
  }, [query, selectedCityLabel]);

  const choose = (city) => {
    onSelect(city);
    setQuery(cityLabel(city));
    setOpen(false);
    setResults([]);
  };

  const handleKeyDown = (event) => {
    if (event.key === 'ArrowDown' && results.length > 0) {
      event.preventDefault();
      setOpen(true);
      setActiveIndex((index) => (index + 1) % results.length);
    } else if (event.key === 'ArrowUp' && results.length > 0) {
      event.preventDefault();
      setActiveIndex((index) => (index <= 0 ? results.length - 1 : index - 1));
    } else if (event.key === 'Enter' && open && activeIndex >= 0) {
      event.preventDefault();
      choose(results[activeIndex]);
    } else if (event.key === 'Escape') {
      setOpen(false);
    }
  };

  return (
    <div className="city-picker">
      <div className={`city-picker-control ${error ? 'is-invalid' : ''}`}>
        <Icon name="pin" size={17} />
        <input
          role="combobox"
          aria-label="Điểm đến"
          aria-required={required}
          aria-invalid={Boolean(error)}
          aria-autocomplete="list"
          aria-expanded={open && (results.length > 0 || searching)}
          aria-controls={listId}
          aria-activedescendant={activeIndex >= 0 ? `${listId}-${activeIndex}` : undefined}
          autoComplete="off"
          value={query}
          onFocus={() => { if (results.length > 0) setOpen(true); }}
          onBlur={() => window.setTimeout(() => setOpen(false), 120)}
          onKeyDown={handleKeyDown}
          onChange={(event) => {
            setQuery(event.target.value);
            setOpen(true);
            if (selectedCity) onSelect(null);
          }}
          placeholder="Tìm thành phố hoặc vùng..."
        />
        {selectedCity && (
          <button type="button" className="city-picker-clear" aria-label="Xóa điểm đến" onClick={() => {
            onSelect(null);
            setQuery('');
          }}>
            <Icon name="close" size={15} />
          </button>
        )}
      </div>
      {open && results.length > 0 && (
        <ul className="city-picker-results" id={listId} role="listbox" aria-label="Điểm đến phù hợp">
          {results.map((city, index) => (
            <li key={city.id} role="presentation">
              <button
                type="button"
                id={`${listId}-${index}`}
                role="option"
                aria-selected={index === activeIndex}
                onMouseDown={(event) => event.preventDefault()}
                onClick={() => choose(city)}
              >
                <strong>{city.name_vi || city.name}</strong>
                <span>
                  {city.name_vi ? `${city.name} · ` : ''}
                  {city.feature_type === 'region' ? 'Vùng hành chính · ' : ''}
                  {countryName(city.country_code)}
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}
      {query.trim().length >= 2 && open && searching && (
        <div className="city-picker-results city-picker-empty" role="status">Đang tìm thành phố...</div>
      )}
      {query.trim().length >= 2 && open && !searching && results.length === 0 && !loadError && (
        <div className="city-picker-results city-picker-empty" role="status">Không tìm thấy điểm đến phù hợp.</div>
      )}
      {error && <small className="field-error" role="alert">{error}</small>}
      {loadError && <small className="city-picker-error" role="alert">{loadError}</small>}
      <small className="city-picker-hint">Chọn thành phố hoặc vùng trong danh mục để xác định điểm đến chính.</small>
    </div>
  );
}
