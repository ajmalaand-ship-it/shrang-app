import numpy as np
from voice_pause import shorten

rate = 1000
track = np.zeros((2,21000),dtype='f')
for a,b in [(6000,7000),(11000,12000),(18000,19500)]:
    track[:,a:b] = .2
track[:,12100:12200] = .003
out, cuts = shorten(track.copy(),rate)
assert cuts == [[0,5.1,0,5.1],[12.2,18,13.2,17]]
assert np.array_equal(out[out!=0],track[track!=0])
assert np.all(out[:,900:1900]==.2)
assert shorten(out,rate)[1] == []
